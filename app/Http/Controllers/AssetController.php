<?php

namespace App\Http\Controllers;

use App\Mail\AssetAgreementMail;
use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Cpu;
use App\Models\Location;
use App\Models\Employee;
use App\Models\Department;
use App\Models\DisplayOption;
use App\Models\Workstation;
use App\Support\CpuCatalog;
use App\Support\DisplayCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class AssetController extends Controller
{
    /**
     * Placeholder value of the "Assigned To" dropdown for assets held by the office
     * (e.g. a security PC) rather than an employee; the name goes in assigned_to_other.
     */
    private const ASSIGNED_TO_OTHER = '__other__';

    private function assigneeRules(Request $request): array
    {
        $isOther = $request->input('assigned_to') === self::ASSIGNED_TO_OTHER;

        return [
            'assigned_to' => ['nullable', $isOther ? Rule::in([self::ASSIGNED_TO_OTHER]) : 'exists:employees,id'],
            'assigned_to_other' => [Rule::requiredIf($isOther), 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Keep exactly one of assigned_to / assigned_to_other set.
     */
    private function normalizeAssignee(array $validated): array
    {
        if (($validated['assigned_to'] ?? null) === self::ASSIGNED_TO_OTHER) {
            $validated['assigned_to'] = null;
            $validated['assigned_to_other'] = trim($validated['assigned_to_other']);
        } else {
            $validated['assigned_to_other'] = null;
        }

        return $validated;
    }

    /**
     * Only fixed asset types (monitors, desktops, ...) can sit at a workstation; anything else is
     * taken off its workstation. A workstation also decides the asset's location.
     */
    private function normalizeWorkstation(array $validated): array
    {
        if (!Asset::isFixedType($validated['type'] ?? null)) {
            $validated['workstation_id'] = null;
        }

        if (!empty($validated['workstation_id'])) {
            $validated['location_id'] = Workstation::whereKey($validated['workstation_id'])->value('location_id');
        }

        return $validated;
    }

    /**
     * Assigning an asset to an employee moves it to the employee's work location. Only applies when
     * the assignee is new (so a location set by hand later is kept) and the asset is not placed at a
     * workstation, whose office always wins.
     */
    private function applyAssigneeLocation(array $validated, ?Asset $asset = null): array
    {
        $assigneeId = $validated['assigned_to'] ?? null;

        if (empty($assigneeId) || !empty($validated['workstation_id'])) {
            return $validated;
        }

        if ($asset && (int) $asset->assigned_to === (int) $assigneeId) {
            return $validated;
        }

        $workLocation = trim((string) Employee::whereKey($assigneeId)->value('work_location'));
        $locationId = $workLocation === '' ? null : Location::where('name', $workLocation)->value('id');

        if ($locationId) {
            $validated['location_id'] = $locationId;
        }

        return $validated;
    }

    private function filteredAssetsQuery(Request $request)
    {
        $query = Asset::with(['brand', 'category', 'location', 'workstation', 'assignedEmployee']);

        if (!auth()->user()->isAdmin()) {
            $query->where('status', 'available');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('asset_tag', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%")
                  ->orWhere('service_tag', 'like', "%{$search}%")
                  ->orWhere('assigned_to_other', 'like', "%{$search}%")
                  ->orWhereHas('workstation', fn ($w) => $w->where('name', 'like', "%{$search}%"))
                  ->orWhere('brand', 'like', "%{$search}%")
                                    ->orWhere('model', 'like', "%{$search}%")
                                    ->orWhereHas('brand', function ($brandQuery) use ($search) {
                                            $brandQuery->where('name', 'like', "%{$search}%");
                                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }

        if ($request->filled('location')) {
            $query->where('location_id', $request->location);
        }

        if ($request->filled('cpu')) {
            $query->where('cpu', $request->cpu);
        }

        if ($request->filled('ram')) {
            $query->where('ram', $request->ram);
        }

        if ($request->filled('storage')) {
            $query->where('storage', $request->storage);
        }

        if ($request->filled('display')) {
            $query->where('display', $request->display);
        }

        if ($request->filled('agreement')) {
            switch ($request->agreement) {
                case 'not_sent':
                    $query->whereNotNull('assigned_to')->whereNull('agreement_sent_at');
                    break;
                case 'pending':
                    $query->whereNotNull('agreement_sent_at')->whereNull('agreement_signed_at');
                    break;
                case 'signed':
                    $query->whereNotNull('agreement_signed_at');
                    break;
            }
        }

        // "Recently / earliest assigned": only assigned assets, ordered by when they were assigned
        // (a column sort, if clicked, still takes over the order).
        $assignedOrder = match ($request->get('assigned')) {
            'recent' => 'desc',
            'earliest' => 'asc',
            default => null,
        };
        if ($assignedOrder) {
            $query->whereNotNull('assets.assigned_at');
        }

        $sortable = ['asset_tag', 'name', 'category', 'location', 'assigned_to', 'status', 'last_seen_at'];
        $sort = $request->get('sort');
        $direction = $request->get('direction') === 'desc' ? 'desc' : 'asc';

        if ($sort && in_array($sort, $sortable, true)) {
            $query->select('assets.*');

            switch ($sort) {
                case 'category':
                    $query->leftJoin('categories', 'categories.id', '=', 'assets.category_id')
                          ->orderBy('categories.name', $direction);
                    break;
                case 'location':
                    $query->leftJoin('locations', 'locations.id', '=', 'assets.location_id')
                          ->orderBy('locations.name', $direction);
                    break;
                case 'assigned_to':
                    $query->leftJoin('employees', 'employees.id', '=', 'assets.assigned_to')
                          ->orderByRaw('COALESCE(employees.name, assets.assigned_to_other) ' . $direction);
                    break;
                default:
                    $query->orderBy('assets.' . $sort, $direction);
            }
        } elseif ($assignedOrder) {
            $query->orderBy('assets.assigned_at', $assignedOrder)->orderBy('assets.id', $assignedOrder);
        } else {
            $query->orderByRaw('CAST(SUBSTRING(asset_tag, 6) AS UNSIGNED) DESC');
        }

        return $query;
    }

    public function index(Request $request)
    {
        $assets = $this->filteredAssetsQuery($request)->paginate(15)->withQueryString();
        $brands = Brand::orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $locations = Location::orderBy('name')->get();

        $filterCpus     = Asset::whereNotNull('cpu')->distinct()->orderBy('cpu')->pluck('cpu');
        $filterRams     = Asset::whereNotNull('ram')->distinct()->orderBy('ram')->pluck('ram');
        $filterStorages = Asset::whereNotNull('storage')->distinct()->orderBy('storage')->pluck('storage');
        $filterDisplays = collect(DisplayCatalog::sort(Asset::whereNotNull('display')->distinct()->pluck('display')));

        return view('assets.index', compact('assets', 'brands', 'categories', 'locations', 'filterCpus', 'filterRams', 'filterStorages', 'filterDisplays'));
    }

    public function export(Request $request)
    {
        $assets = $this->filteredAssetsQuery($request)->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="assets_' . now()->format('Y-m-d_His') . '.csv"',
        ];

        $callback = function () use ($assets) {
            $h = fopen('php://output', 'w');
            fputcsv($h, [
                'Asset Tag', 'Name', 'Type', 'Brand', 'Model', 'Serial Number', 'Service Tag',
                'Category', 'Location', 'Assigned To', 'Status',
                'CPU', 'RAM', 'Storage', 'Display',
                'Purchase Date', 'Purchase Cost', 'Warranty Expiry', 'Last Seen',
            ]);

            foreach ($assets as $asset) {
                fputcsv($h, [
                    $asset->asset_tag,
                    $asset->name,
                    $asset->type,
                    $asset->brand_label,
                    $asset->model,
                    $asset->serial_number,
                    $asset->service_tag,
                    $asset->category?->name,
                    $asset->location?->name,
                    $asset->assignee_name,
                    $asset->status_label,
                    $asset->cpu,
                    $asset->ram,
                    $asset->storage,
                    $asset->display,
                    $asset->purchase_date?->format('Y-m-d'),
                    $asset->purchase_cost,
                    $asset->warranty_expiry?->format('Y-m-d'),
                    $asset->last_seen_at?->format('Y-m-d H:i'),
                ]);
            }

            fclose($h);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function create()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $brands = Brand::orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $locations = Location::orderBy('name')->get();
        $employees = Employee::orderBy('name')->get();
        $allCpus = Cpu::orderBy('name')->pluck('name')
            ->merge(Asset::whereNotNull('cpu')->where('cpu', '!=', '')->distinct()->orderBy('cpu')->pluck('cpu'))
            ->unique()
            ->values();
        $cpuGroups = CpuCatalog::groups($allCpus);
        $displayOptions = $this->displayOptions();
        $workstationOptions = WorkstationController::workstationOptions();
        return view('assets.create', compact('brands', 'categories', 'locations', 'employees', 'cpuGroups', 'displayOptions', 'workstationOptions'));
    }

    public function storeCpu(Request $request)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
        ]);

        $cpu = Cpu::firstOrCreate(['name' => trim($validated['name'])]);

        return response()->json([
            'value' => $cpu->name,
            'text' => $cpu->name,
            'group' => CpuCatalog::groupFor($cpu->name),
        ]);
    }

    public function storeDisplay(Request $request)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'regex:/^\s*\d+(?:\.\d+)?\s*"?\s*$/'],
        ]);

        $value = DisplayCatalog::normalize($validated['name']);
        if (mb_strlen($value) > 50) {
            return response()->json([
                'message' => 'The display measurement must be 49 characters or fewer.',
                'errors' => ['name' => ['The display measurement must be 49 characters or fewer.']],
            ], 422);
        }

        $display = DisplayOption::firstOrCreate(['value' => $value]);

        return response()->json([
            'value' => $display->value,
            'text' => $display->value,
        ]);
    }

    private function displayOptions()
    {
        return collect(DisplayCatalog::sort(
            DisplayOption::orderBy('value')->pluck('value')
                ->merge(Asset::whereNotNull('display')->where('display', '!=', '')->distinct()->pluck('display'))
        ));
    }

    public function store(Request $request)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $typePrefix = match($request->input('type')) {
            'desktop'      => 'ISSBD',
            'smartphone'   => 'ISSBS',
            'tablet'       => 'ISSBT',
            'monitor'      => 'ISSBM',
            'speakerphone' => 'ISSBP',
            default        => 'ISSBL',
        };
        $request->merge(['asset_tag' => $typePrefix . trim($request->input('asset_tag_suffix', ''))]);

        $validated = $request->validate([
            'type' => 'nullable|in:laptop,desktop,smartphone,tablet,monitor,speakerphone',
            'asset_tag' => 'required|string|max:255|unique:assets,asset_tag',
            'name' => 'nullable|string|max:255', // set from the asset tag (Asset::nameFromTag)
            'brand_id' => 'nullable|exists:brands,id',
            'brand' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'serial_number' => 'nullable|string|max:255',
            'service_tag' => 'nullable|string|max:255',
            'category_id' => 'nullable|exists:categories,id',
            'location_id' => 'nullable|exists:locations,id',
            'workstation_id' => 'nullable|exists:workstations,id',
            ...$this->assigneeRules($request),
            'status' => 'required|in:available,in_use,under_maintenance,retired,lost',
            'purchase_date' => 'nullable|date',
            'purchase_cost' => 'nullable|numeric|min:0',
            'warranty_expiry' => 'nullable|date',
            'notes' => 'nullable|string',
            'photo' => 'nullable|image|max:2048',
            'cpu' => 'nullable|string|max:100',
            'ram' => 'nullable|string|max:50',
            'storage' => 'nullable|string|max:100',
            'display' => 'nullable|string|max:50',
        ], [
            'assigned_to_other.required' => 'Enter who or what this asset is assigned to.',
        ]);
        $validated = $this->applyAssigneeLocation($this->normalizeWorkstation($this->normalizeAssignee($validated)));
        $validated['brand'] = null;
        if (!empty($validated['brand_id'])) {
            $validated['brand'] = Brand::whereKey($validated['brand_id'])->value('name');
        }

        // Assigning an available asset (to someone or to a workstation) marks it as in use.
        $isAssigned = !empty($validated['assigned_to']) || !empty($validated['assigned_to_other']) || !empty($validated['workstation_id']);
        if ($isAssigned && $validated['status'] === 'available') {
            $validated['status'] = 'in_use';
        }

        if ($request->hasFile('photo')) {
            $validated['photo_path'] = $request->file('photo')->store('assets/photos', 'public');
        }

        $asset = Asset::create($validated);

        AssetHistory::create([
            'asset_id' => $asset->id,
            'user_id' => auth()->id(),
            'action' => 'created',
            'notes' => 'Asset created',
        ]);

        if ($asset->workstation) {
            $asset->recordWorkstationMove(null, $asset->workstation);
        }

        return redirect()->route('assets.show', $asset)->with('success', 'Asset created successfully.');
    }

    /**
     * Fields a duplicate takes from the original. Bulk purchases share these; tags (and so names),
     * serials, assignment, workstation and agreement stay per unit.
     */
    private const DUPLICATED_FIELDS = [
        'type', 'brand', 'brand_id', 'model', 'category_id', 'location_id',
        'cpu', 'ram', 'storage', 'display', 'purchase_date', 'purchase_cost', 'warranty_expiry', 'notes',
    ];

    /**
     * The 5-letter type prefix of an asset tag (ISSBL023 -> ISSBL).
     */
    private function tagPrefix(Asset $asset): string
    {
        return substr((string) $asset->asset_tag, 0, 5);
    }

    public function duplicate(Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        // Copies count up from the original's tag (ISSBL023 -> 024, 025, ...), skipping numbers
        // already in use and keeping the original's zero padding.
        $prefix = $this->tagPrefix($asset);
        $originalSuffix = substr((string) $asset->asset_tag, 5);
        $usedNumbers = Asset::where('asset_tag', 'like', $prefix . '%')->pluck('asset_tag')
            ->map(fn ($tag) => substr($tag, 5))
            ->filter(fn ($suffix) => ctype_digit($suffix))
            ->map(fn ($suffix) => (int) $suffix)
            ->unique()
            ->values();
        $startAfter = ctype_digit($originalSuffix) ? (int) $originalSuffix : (int) ($usedNumbers->max() ?? 0);

        $asset->load(['brand', 'category', 'location']);

        return view('assets.duplicate', [
            'asset' => $asset,
            'prefix' => $prefix,
            'startAfter' => $startAfter,
            'usedNumbers' => $usedNumbers->filter(fn ($n) => $n > $startAfter)->values(),
            'padWidth' => ctype_digit($originalSuffix) ? strlen($originalSuffix) : 3,
            'nameLabel' => Asset::NAME_LABELS[$asset->type ?: array_search($prefix, Asset::TYPE_PREFIXES, true)] ?? '',
        ]);
    }

    public function storeDuplicates(Request $request, Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $prefix = $this->tagPrefix($asset);
        $items = collect($request->input('items', []))->values()->map(fn ($item) => [
            'asset_tag_suffix' => trim((string) ($item['asset_tag_suffix'] ?? '')),
            'asset_tag' => $prefix . trim((string) ($item['asset_tag_suffix'] ?? '')),
            'serial_number' => trim((string) ($item['serial_number'] ?? '')) ?: null,
            'service_tag' => trim((string) ($item['service_tag'] ?? '')) ?: null,
        ]);
        $request->merge(['items' => $items->all()]);

        $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.asset_tag_suffix' => 'required|string|max:50',
            'items.*.asset_tag' => 'distinct|unique:assets,asset_tag',
            'items.*.serial_number' => 'nullable|string|max:255',
            'items.*.service_tag' => 'nullable|string|max:255',
        ], [
            'items.*.asset_tag_suffix.required' => 'Enter an asset tag.',
            'items.*.asset_tag.distinct' => 'This tag is used twice in the list.',
            'items.*.asset_tag.unique' => ':input already exists.',
        ]);

        // The same serial twice in the list is almost certainly a typo.
        $serials = $items->pluck('serial_number')->filter();
        $repeated = $serials->duplicates()->unique();
        if ($repeated->isNotEmpty()) {
            $errors = [];
            foreach ($items as $i => $item) {
                if ($item['serial_number'] && $repeated->contains($item['serial_number'])) {
                    $errors["items.$i.serial_number"] = 'This serial number is used twice in the list.';
                }
            }
            throw ValidationException::withMessages($errors);
        }

        $base = collect($asset->only(self::DUPLICATED_FIELDS))->all();

        $created = DB::transaction(function () use ($items, $base, $asset) {
            return $items->map(function ($item) use ($base, $asset) {
                $copy = Asset::create(array_merge($base, [
                    'asset_tag' => $item['asset_tag'],
                    'serial_number' => $item['serial_number'],
                    'service_tag' => $item['service_tag'],
                    'status' => 'available',
                    // Each copy gets its own photo file, so deleting one asset leaves the others intact.
                    'photo_path' => $this->copyPhoto($asset->photo_path),
                ]));

                AssetHistory::create([
                    'asset_id' => $copy->id,
                    'user_id' => auth()->id(),
                    'action' => 'created',
                    'notes' => 'Asset created as a duplicate of ' . $asset->asset_tag,
                ]);

                return $copy;
            });
        });

        $tags = $created->pluck('asset_tag');
        $message = $created->count() . ' ' . str('copy')->plural($created->count()) . ' of ' . $asset->asset_tag . ' created: ' . $tags->implode(', ') . '.';

        // Names differ per unit, so show the batch by its shared model when there is one.
        return redirect()->route('assets.index', $asset->model ? ['search' => $asset->model] : [])->with('success', $message);
    }

    private function copyPhoto(?string $path): ?string
    {
        $disk = Storage::disk('public');
        if (!$path || !$disk->exists($path)) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $newPath = 'assets/photos/' . Str::random(40) . ($extension ? '.' . $extension : '');
        $disk->copy($path, $newPath);

        return $newPath;
    }

    public function show(Asset $asset)
    {
        if (!auth()->user()->isAdmin() && $asset->status !== 'available') {
            abort(403);
        }

        $asset->load([
            'brand',
            'category',
            'location',
            'workstation.location',
            'assignedEmployee',
            'histories.user',
        ]);

        $movements = $asset->movements()->with('user')->limit(10)->get();
        $workstationOptions = $asset->isFixed() && auth()->user()->isAdmin()
            ? WorkstationController::workstationOptions()
            : collect();

        $relationNameMaps = [
            'category_id' => Category::pluck('name', 'id'),
            'location_id' => Location::pluck('name', 'id'),
            'assigned_to' => Employee::pluck('name', 'id'),
            'brand_id' => Brand::pluck('name', 'id'),
        ];
        $dateFields = ['purchase_date', 'warranty_expiry', 'last_seen_at'];

        $activityTimeline = $asset->histories->map(function ($history) use ($relationNameMaps, $dateFields) {
            $changes = collect($history->changes ?? [])
                ->reject(fn ($change, $field) => $field === 'photo')
                ->map(function ($change, $field) use ($relationNameMaps, $dateFields) {
                    $old = $change['old'] ?? null;
                    $new = $change['new'] ?? null;

                    if (is_array($old)) {
                        $old = !empty($old) ? json_encode($old) : null;
                    }
                    if (is_array($new)) {
                        $new = !empty($new) ? json_encode($new) : null;
                    }

                    if (isset($relationNameMaps[$field])) {
                        $old = $old ? ($relationNameMaps[$field][$old] ?? $old) : null;
                        $new = $new ? ($relationNameMaps[$field][$new] ?? $new) : null;
                    } elseif ($field === 'last_seen_at') {
                        $old = $old ? \Carbon\Carbon::parse($old)->format('M d, Y h:i A') : null;
                        $new = $new ? \Carbon\Carbon::parse($new)->format('M d, Y h:i A') : null;
                    } elseif (in_array($field, $dateFields, true)) {
                        $old = $old ? \Carbon\Carbon::parse($old)->format('M d, Y') : null;
                        $new = $new ? \Carbon\Carbon::parse($new)->format('M d, Y') : null;
                    } elseif ($field === 'photo_path') {
                        $old = $old ? basename($old) : null;
                        $new = $new ? basename($new) : null;
                    }

                    $labels = [
                        'category_id' => 'Category',
                        'location_id' => 'Location',
                        'brand_id' => 'Brand',
                        'assigned_to' => 'Assigned To',
                        'assigned_to_other' => 'Assigned To (Non-employee)',
                        'photo_path' => 'Photo',
                    ];

                    return [
                        'label' => $labels[$field] ?? ucwords(str_replace('_', ' ', $field)),
                        'old' => $old ?? '—',
                        'new' => $new ?? '—',
                    ];
                })->values();

            return (object) [
                'type' => 'asset_history',
                'at' => $history->created_at,
                'title' => ucwords(str_replace('_', ' ', $history->action)),
                'by' => $history->user?->name ?? 'System',
                'notes' => $history->notes,
                'changes' => $changes,
                'icon' => match ($history->action) {
                    'created' => 'plus',
                    'status_changed' => 'arrow-repeat',
                    'reclaimed' => 'box-arrow-in-left',
                    'moved' => 'arrows-move',
                    'agreement_sent' => 'envelope',
                    'agreement_signed' => 'check2-circle',
                    default => 'pencil',
                },
            ];
        })->sortByDesc('at')->take(15)->values();

        $qrCode = QrCode::size(140)->margin(1)->generate(route('assets.show', $asset));

        return view('assets.show', compact('asset', 'activityTimeline', 'qrCode', 'movements', 'workstationOptions'));
    }

    public function label(Asset $asset)
    {
        if (!auth()->user()->isAdmin() && $asset->status !== 'available') {
            abort(403);
        }

        $qrCode = QrCode::size(220)->margin(1)->generate(route('assets.show', $asset));

        return view('assets.label', compact('asset', 'qrCode'));
    }

    public function edit(Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $brands = Brand::orderBy('name')->get();
        $categories = Category::orderBy('name')->get();
        $locations = Location::orderBy('name')->get();
        $employees = Employee::orderBy('name')->get();
        $departments = Department::orderBy('name')->get();
        $allCpus = Cpu::orderBy('name')->pluck('name')
            ->merge(Asset::whereNotNull('cpu')->where('cpu', '!=', '')->distinct()->orderBy('cpu')->pluck('cpu'))
            ->unique()
            ->values();
        $cpuGroups = CpuCatalog::groups($allCpus);
        $displayOptions = $this->displayOptions();
        $workstationOptions = WorkstationController::workstationOptions();
        return view('assets.edit', compact('asset', 'brands', 'categories', 'locations', 'employees', 'departments', 'cpuGroups', 'displayOptions', 'workstationOptions'));
    }

    public function update(Request $request, Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $typePrefix = match($request->input('type')) {
            'desktop'      => 'ISSBD',
            'smartphone'   => 'ISSBS',
            'tablet'       => 'ISSBT',
            'monitor'      => 'ISSBM',
            'speakerphone' => 'ISSBP',
            default        => 'ISSBL',
        };
        $request->merge(['asset_tag' => $typePrefix . trim($request->input('asset_tag_suffix', ''))]);

        $validated = $request->validate([
            'type' => 'nullable|in:laptop,desktop,smartphone,tablet,monitor,speakerphone',
            'asset_tag' => 'required|string|max:255|unique:assets,asset_tag,' . $asset->id,
            'name' => 'nullable|string|max:255', // set from the asset tag (Asset::nameFromTag)
            'brand_id' => 'nullable|exists:brands,id',
            'brand' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'serial_number' => 'nullable|string|max:255',
            'service_tag' => 'nullable|string|max:255',
            'category_id' => 'nullable|exists:categories,id',
            'location_id' => 'nullable|exists:locations,id',
            'workstation_id' => 'nullable|exists:workstations,id',
            ...$this->assigneeRules($request),
            'last_seen_at' => 'nullable|date_format:Y-m-d\TH:i',
            'status' => 'required|in:available,in_use,under_maintenance,retired,lost',
            'purchase_date' => 'nullable|date',
            'purchase_cost' => 'nullable|numeric|min:0',
            'warranty_expiry' => 'nullable|date',
            'notes' => 'nullable|string',
            'photo' => 'nullable|image|max:2048',
            'cpu' => 'nullable|string|max:100',
            'ram' => 'nullable|string|max:50',
            'storage' => 'nullable|string|max:100',
            'display' => 'nullable|string|max:50',
        ], [
            'assigned_to_other.required' => 'Enter who or what this asset is assigned to.',
        ]);
        $validated = $this->applyAssigneeLocation($this->normalizeWorkstation($this->normalizeAssignee($validated)), $asset);

        $changes = [];

        $validated['brand'] = null;
        if (!empty($validated['brand_id'])) {
            $validated['brand'] = Brand::whereKey($validated['brand_id'])->value('name');
        }

        // Keep status in sync with assignment: assigning an available asset (to someone or to a
        // workstation) marks it in use; clearing the assignment frees it back to available.
        $isAssigned = !empty($validated['assigned_to']) || !empty($validated['assigned_to_other']) || !empty($validated['workstation_id']);
        if ($isAssigned && $validated['status'] === 'available') {
            $validated['status'] = 'in_use';
        } elseif (!$isAssigned && $validated['status'] === 'in_use') {
            $validated['status'] = 'available';
        }

        if ($request->hasFile('photo')) {
            if ($asset->photo_path && Storage::disk('public')->exists($asset->photo_path)) {
                Storage::disk('public')->delete($asset->photo_path);
            }
            $validated['photo_path'] = $request->file('photo')->store('assets/photos', 'public');
        }

        // Workstation changes go to the movement log (below) rather than the generic change list.
        $oldWorkstation = $asset->workstation;
        $workstationChanged = (int) $asset->workstation_id !== (int) ($validated['workstation_id'] ?? null);

        foreach (collect($validated)->except(['photo', 'workstation_id']) as $key => $value) {
            if ($asset->$key != $value) {
                $changes[$key] = ['old' => $asset->$key, 'new' => $value];
            }
        }

        if (array_key_exists('assigned_to', $validated) && $validated['assigned_to'] != $asset->assigned_to) {
            $validated['agreement_token'] = null;
            $validated['agreement_sent_at'] = null;
            $validated['agreement_signed_at'] = null;
            $validated['agreement_signature_path'] = null;
            $validated['agreement_signed_name'] = null;
        }

        $asset->update($validated);

        if (!empty($changes)) {
            AssetHistory::create([
                'asset_id' => $asset->id,
                'user_id' => auth()->id(),
                'action' => 'updated',
                'notes' => 'Asset information updated',
                'changes' => $changes,
            ]);
        }

        if ($workstationChanged) {
            $asset->unsetRelation('workstation');
            $asset->recordWorkstationMove($oldWorkstation, $asset->workstation);
        }

        $returnTo = $request->input('return');
        $showUrl = route('assets.show', $asset);
        if ($returnTo && str_starts_with($returnTo, '/assets')) {
            $showUrl .= '?return=' . urlencode($returnTo);
        }

        return redirect($showUrl)->with('success', 'Asset updated successfully.');
    }

    public function destroy(Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        if ($asset->photo_path && Storage::disk('public')->exists($asset->photo_path)) {
            Storage::disk('public')->delete($asset->photo_path);
        }

        $asset->delete();
        return redirect()->route('assets.index')->with('success', 'Asset deleted successfully.');
    }

    public function bulkDestroy(Request $request)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:assets,id',
        ]);

        $deleted = Asset::whereIn('id', $validated['ids'])->delete();

        return redirect()->back()->with('success', $deleted . ' asset(s) deleted successfully.');
    }

    public function destroyAll()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $deleted = Asset::query()->delete();

        return redirect()->back()->with('success', $deleted . ' asset(s) deleted successfully.');
    }

    public function updateStatus(Request $request, Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => 'required|in:available,in_use,under_maintenance,retired,lost',
            'notes' => 'nullable|string',
        ]);

        $oldStatus = $asset->status;
        $asset->update([
            'status' => $validated['status'],
            'last_seen_at' => now(),
        ]);

        AssetHistory::create([
            'asset_id' => $asset->id,
            'user_id' => auth()->id(),
            'action' => 'status_changed',
            'notes' => $validated['notes'] ?? 'Status updated',
            'changes' => ['status' => ['old' => $oldStatus, 'new' => $validated['status']]],
        ]);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'status' => $asset->fresh()->status_label]);
        }

        return redirect()->route('assets.show', $asset)->with('success', 'Asset status updated.');
    }

    public function sendAgreement(Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        if (!$asset->assigned_to || !$asset->assignedEmployee) {
            return redirect()->back()->with('error', 'Assign this asset to an employee before sending an agreement.');
        }

        if (!$asset->assignedEmployee->email) {
            return redirect()->back()->with('error', 'The assigned employee has no email address on file.');
        }

        $asset->update([
            'agreement_token' => Str::random(48),
            'agreement_sent_at' => now(),
            'agreement_signed_at' => null,
            'agreement_signature_path' => null,
            'agreement_signed_name' => null,
        ]);

        Mail::to($asset->assignedEmployee->email)->send(new AssetAgreementMail($asset));

        AssetHistory::create([
            'asset_id' => $asset->id,
            'user_id' => auth()->id(),
            'action' => 'agreement_sent',
            'notes' => 'Agreement sent to ' . $asset->assignedEmployee->name . ' for e-signature',
        ]);

        return redirect()->back()->with('success', 'Agreement sent to ' . $asset->assignedEmployee->name . ' for signature.');
    }

    /**
     * Move a fixed asset to another workstation, or take it off its workstation when none is given.
     */
    public function move(Request $request, Asset $asset)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'workstation_id' => 'nullable|exists:workstations,id',
            'notes' => 'nullable|string|max:500',
        ]);

        if (!$asset->isFixed()) {
            return back()->with('error', 'Only desktops, monitors and speakerphones can be placed at a workstation.');
        }

        $to = !empty($validated['workstation_id']) ? Workstation::with('location')->find($validated['workstation_id']) : null;

        if (!$asset->moveToWorkstation($to, $validated['notes'] ?? null)) {
            return back()->with('error', $to ? "{$asset->asset_tag} is already at {$to->name}." : "{$asset->asset_tag} isn't at a workstation.");
        }

        return back()->with('success', $to ? "{$asset->asset_tag} moved to {$to->label}." : "{$asset->asset_tag} removed from its workstation.");
    }

    public function live()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $assets = Asset::with(['brand', 'category', 'location', 'assignedEmployee'])
            ->orderBy('last_seen_at', 'desc')
            ->paginate(20);

        $statusCounts = Asset::selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return view('assets.live', compact('assets', 'statusCounts'));
    }
}

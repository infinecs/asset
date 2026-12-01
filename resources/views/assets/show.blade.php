@extends('layouts.app')

@section('title', $asset->name . ' - IT Asset Management')
@section('page-title', 'Asset Details')

@section('content')
@php $safeReturn = request('return') && str_starts_with(request('return'), '/assets') ? request('return') : null; @endphp
<div class="mb-6 flex items-center justify-between">
    <div>
        <h5 class="mb-1 text-lg font-semibold text-slate-900 dark:text-white">{{ $asset->name }}</h5>
        <code class="text-slate-500 dark:text-slate-400">{{ $asset->asset_tag ?? '-' }}</code>
    </div>
    <div class="flex gap-2">
        @if(auth()->user()->isStaff())
        <a href="{{ route('assets.edit', $asset) }}{{ $safeReturn ? '?return=' . urlencode($safeReturn) : '' }}" class="btn btn-primary btn-sm">
            <i class="bi bi-pencil"></i>Edit
        </a>
        @endif
        @if(auth()->user()->isAdmin())
        <a href="{{ route('assets.duplicate', $asset) }}" class="btn btn-outline btn-sm" title="Create copies with the same specs, e.g. for a bulk purchase">
            <i class="bi bi-copy"></i>Duplicate
        </a>
        @endif
        <a href="{{ $safeReturn ? url($safeReturn) : route('assets.index') }}" class="btn btn-outline btn-sm">
            <i class="bi bi-arrow-left"></i>Back
        </a>
    </div>
</div>

<div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
    <!-- Asset Details -->
    <div class="lg:col-span-8">
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Asset Information</h6>
                <span class="badge badge-{{ $asset->status_badge }} px-3 py-1.5">
                    <span class="status-dot {{ $asset->status }}"></span>{{ $asset->status_label }}
                </span>
            </div>
            <div class="card-body">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Asset Tag</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100"><code>{{ $asset->asset_tag ?? '-' }}</code></div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Serial Number</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->serial_number ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Service Tag</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->service_tag ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Brand</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->brand_label }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Model</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->model ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Category</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->category?->name ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Location</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->location?->name ?? '-' }}</div>
                    </div>
                    @if($asset->isFixed())
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Workstation</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">
                            @if($asset->workstation && auth()->user()->isAdmin())
                            <a href="{{ route('workstations.show', $asset->workstation) }}" class="hover:text-primary-600 dark:hover:text-primary-400">{{ $asset->workstation->name }}</a>
                            @else
                            {{ $asset->workstation?->name ?? 'Not at a workstation' }}
                            @endif
                        </div>
                    </div>
                    @endif
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Assigned To</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->assignee_name ?? 'Unassigned' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Last Seen</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->last_seen_at ? $asset->last_seen_at->format('d M Y H:i') : 'Never' }}</div>
                    </div>
                    @if($asset->notes)
                    <div class="sm:col-span-2">
                        <label class="text-sm text-slate-500 dark:text-slate-400">Notes</label>
                        <div class="text-slate-700 dark:text-slate-300">{{ $asset->notes }}</div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Purchase Info -->
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Purchase Information</h6>
            </div>
            <div class="card-body">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Purchase Date</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->purchase_date ? $asset->purchase_date->format('d M Y') : '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Purchase Cost</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->purchase_cost ? 'MYR ' . number_format($asset->purchase_cost, 2) : '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Warranty Expiry</label>
                        <div class="font-semibold">
                            @if($asset->warranty_expiry)
                                @if($asset->isWarrantyExpired())
                                    <span class="text-red-600 dark:text-red-400"><i class="bi bi-x-circle me-1"></i>{{ $asset->warranty_expiry->format('d M Y') }} (Expired)</span>
                                @elseif($asset->isWarrantyExpiringSoon())
                                    <span class="text-amber-600 dark:text-amber-400"><i class="bi bi-exclamation-triangle me-1"></i>{{ $asset->warranty_expiry->format('d M Y') }} (Expiring soon)</span>
                                @else
                                    <span class="text-green-600 dark:text-green-400"><i class="bi bi-check-circle me-1"></i>{{ $asset->warranty_expiry->format('d M Y') }}</span>
                                @endif
                            @else
                                <span class="text-slate-800 dark:text-slate-100">-</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Technical Details -->
        @if($asset->cpu || $asset->ram || $asset->storage || $asset->display)
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100"><i class="bi bi-cpu me-2 text-slate-400"></i>Technical Details</h6>
            </div>
            <div class="card-body">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">CPU</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->cpu ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">RAM</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->ram ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Storage</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->storage ?? '-' }}</div>
                    </div>
                    <div>
                        <label class="text-sm text-slate-500 dark:text-slate-400">Display</label>
                        <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $asset->display ?? '-' }}</div>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- History -->
        <div class="card">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100"><i class="bi bi-clock-history me-2 text-slate-400"></i>Activity History</h6>
            </div>
            <div class="card-body">
                @forelse($activityTimeline as $activity)
                <div class="flex gap-3">
                    <div class="flex flex-col items-center">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 dark:bg-primary-900/40">
                            <i class="bi bi-{{ $activity->icon }} text-sm text-primary-600 dark:text-primary-400"></i>
                        </div>
                        @if(!$loop->last)
                        <div class="mt-1 w-px flex-1 bg-slate-200 dark:bg-slate-800"></div>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1 pb-5 last:pb-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $activity->title }}</div>
                            <div class="text-xs text-slate-400 dark:text-slate-500">{{ $activity->at->diffForHumans() }}</div>
                        </div>
                        <div class="text-xs text-slate-500 dark:text-slate-400">by {{ $activity->by }}</div>
                        @if($activity->notes)
                        <div class="mt-1 text-sm text-slate-500 dark:text-slate-400 break-words">{{ $activity->notes }}</div>
                        @endif
                        @if(!empty($activity->changes))
                        <div class="mt-2 space-y-1.5 rounded-lg bg-slate-50 p-3 dark:bg-slate-800/50">
                            @foreach($activity->changes as $change)
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-semibold text-slate-600 dark:text-slate-300">{{ $change['label'] }}:</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ $change['old'] }}</span>
                                <i class="bi bi-arrow-right text-slate-400"></i>
                                <span class="font-medium text-slate-700 dark:text-slate-200">{{ $change['new'] }}</span>
                            </div>
                            @endforeach
                        </div>
                        @endif
                    </div>
                </div>
                @empty
                <div class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">No history</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="lg:col-span-4">
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Asset Photo</h6>
            </div>
            <div class="card-body text-center">
                @if($asset->photo_path)
                <img src="{{ asset('storage/' . $asset->photo_path) }}" alt="{{ $asset->name }}" class="mx-auto max-h-60 w-full rounded-lg border border-slate-200 object-cover dark:border-slate-700">
                @else
                <div class="py-8 text-sm text-slate-400">No photo uploaded.</div>
                @endif
            </div>
        </div>

        <!-- Workstation -->
        @if($asset->isFixed() && auth()->user()->isAdmin())
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Workstation</h6>
            </div>
            <div class="card-body">
                <div class="mb-4 flex items-center gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 dark:bg-slate-800">
                        <i class="bi bi-{{ $asset->type_icon }} text-slate-500"></i>
                    </div>
                    <div class="min-w-0">
                        @if($asset->workstation)
                        <a href="{{ route('workstations.show', $asset->workstation) }}" class="font-semibold text-slate-800 hover:text-primary-600 dark:text-slate-100 dark:hover:text-primary-400">{{ $asset->workstation->name }}</a>
                        <div class="text-xs text-slate-500 dark:text-slate-400">{{ $asset->workstation->location?->name }}</div>
                        @else
                        <div class="font-semibold text-slate-500 dark:text-slate-400">Not at a workstation</div>
                        @endif
                    </div>
                </div>

                @if($workstationOptions->isEmpty())
                <p class="mb-0 text-sm text-slate-400">No workstations yet. <a href="{{ route('workstations.create') }}" class="text-primary-600 hover:underline dark:text-primary-400">Add one</a></p>
                @else
                @include('workstations._move-form', ['formId' => 'asset-move-form'])
                @endif

                @if($movements->isNotEmpty())
                <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <div class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Recent moves</div>
                    <ul class="space-y-2">
                        @foreach($movements as $movement)
                        <li class="text-sm">
                            <div class="text-slate-700 dark:text-slate-300">
                                {{ $movement->from_label ?? 'Storage' }} <i class="bi bi-arrow-right text-slate-400"></i> {{ $movement->to_label ?? 'Storage' }}
                            </div>
                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $movement->created_at->format('d M Y') }} · {{ $movement->user?->name ?? 'System' }}@if($movement->notes) · {{ $movement->notes }}@endif
                            </div>
                        </li>
                        @endforeach
                    </ul>
                </div>
                @endif
            </div>
        </div>
        @endif

        <!-- QR Code -->
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Asset QR Code</h6>
            </div>
            <div class="card-body flex flex-col items-center gap-3 text-center">
                <div class="rounded-lg bg-white p-2">{!! $qrCode !!}</div>
                <a href="{{ route('assets.label', $asset) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-printer"></i>Print Label
                </a>
            </div>
        </div>

        <!-- Assignment Agreement -->
        @if(auth()->user()->isStaff())
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Assignment Agreement</h6>
            </div>
            <div class="card-body">
                @if($asset->assigned_to_other)
                <div class="py-4 text-center text-sm text-slate-400">Agreements aren't needed for non-employee assignments.</div>
                @elseif(!$asset->assigned_to)
                <div class="py-4 text-center text-sm text-slate-400">Assign this asset to an employee to send an e-signature agreement.</div>
                @elseif($asset->agreement_signed_at)
                <div class="mb-3 flex items-center gap-2 text-sm text-green-600 dark:text-green-400">
                    <i class="bi bi-check2-circle"></i>
                    Signed by {{ $asset->agreement_signed_name }} on {{ $asset->agreement_signed_at->format('d M Y, h:i A') }}
                </div>
                @if($asset->agreement_signature_path)
                <img src="{{ asset('storage/' . $asset->agreement_signature_path) }}" alt="Signature" class="mb-3 max-h-20 rounded border border-slate-200 bg-white p-2 dark:border-slate-700">
                @endif
                <a href="{{ route('agreements.show', $asset->agreement_token) }}" target="_blank" class="btn btn-outline-primary btn-sm w-full mb-2">
                    <i class="bi bi-file-earmark-text"></i>View / Print / Download Document
                </a>
                <form method="POST" action="{{ route('assets.agreement.send', $asset) }}" onsubmit="return confirm('Send a new agreement to sign? This will replace the current signed agreement.')">
                    @csrf
                    <button class="btn btn-outline btn-sm w-full">
                        <i class="bi bi-envelope"></i>Send New Agreement
                    </button>
                </form>
                @else
                @if($asset->agreement_sent_at)
                <div class="mb-3 flex items-center gap-2 text-sm text-amber-600 dark:text-amber-400">
                    <i class="bi bi-hourglass-split"></i>
                    Pending signature — sent {{ $asset->agreement_sent_at->diffForHumans() }}
                </div>
                @endif
                <form method="POST" action="{{ route('assets.agreement.send', $asset) }}">
                    @csrf
                    <button class="btn btn-primary btn-sm w-full">
                        <i class="bi bi-envelope"></i>{{ $asset->agreement_sent_at ? 'Resend Agreement' : 'Send Agreement to Sign' }}
                    </button>
                </form>
                @endif

                @if(auth()->user()->isSuperAdmin())
                <a href="{{ route('assets.agreement.preview', $asset) }}" target="_blank" class="btn btn-outline btn-sm w-full mt-2" title="Superadmin only: see the signing page as the employee sees it. Nothing is saved.">
                    <i class="bi bi-eye"></i>Preview Signing Page
                </a>
                @endif
            </div>
        </div>
        @endif

        <!-- Quick Status Update -->
        @if(auth()->user()->isStaff())
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Update Status</h6>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('assets.update-status', $asset) }}">
                    @csrf
                    @method('PATCH')
                    <div class="mb-3">
                        <select name="status" class="field-input">
                            @foreach(['available', 'in_use', 'under_maintenance', 'retired', 'lost'] as $s)
                            <option value="{{ $s }}" {{ $asset->status == $s ? 'selected' : '' }}>
                                {{ ucwords(str_replace('_', ' ', $s)) }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <textarea name="notes" class="field-input" rows="2" placeholder="Update notes..."></textarea>
                    </div>
                    <button class="btn btn-primary w-full">
                        <i class="bi bi-arrow-repeat"></i>Update Status
                    </button>
                </form>
            </div>
        </div>
        @endif
    </div>
</div>

@if($asset->isFixed() && auth()->user()->isAdmin() && $workstationOptions->isNotEmpty())
{{-- Phones: the workstation card sits far down the page, so keep "Scan desk" within thumb reach. --}}
<div class="h-20 lg:hidden"></div>
<div class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-3 border-t border-slate-200 bg-white/95 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur dark:border-slate-800 dark:bg-slate-900/95 lg:hidden">
    <div class="min-w-0 flex-1">
        <div class="text-xs text-slate-500 dark:text-slate-400">Workstation</div>
        <div class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $asset->workstation?->name ?? 'Not at a workstation' }}</div>
    </div>
    <button type="button" data-ws-scan="asset-move-form" class="btn btn-primary shrink-0 px-4 py-3 text-base">
        <i class="bi bi-qr-code-scan"></i>Scan desk
    </button>
</div>
@endif
@endsection

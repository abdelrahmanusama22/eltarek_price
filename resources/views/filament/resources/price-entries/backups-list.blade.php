@php
    $isRtl = app()->getLocale() === 'ar';
@endphp
<div class="space-y-3">
    @if ($backups->isEmpty())
        <div class="p-6 text-center text-sm text-gray-500 dark:text-gray-400 rounded-lg border border-dashed border-gray-300 dark:border-gray-700">
            {{ __('admin.backup.no_backups') }}
        </div>
    @else
        <div class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-x-auto max-h-72 overflow-y-auto">
            <table class="w-full {{ $isRtl ? 'text-right' : 'text-left' }} text-xs divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-100 dark:bg-gray-800 sticky top-0 z-10 text-gray-700 dark:text-gray-300 font-semibold">
                    <tr>
                        <th class="px-3 py-2">{{ __('admin.backup.col_id') }}</th>
                        <th class="px-3 py-2">{{ __('admin.backup.col_label') }}</th>
                        <th class="px-3 py-2">{{ __('admin.backup.col_reason') }}</th>
                        <th class="px-3 py-2">{{ __('admin.backup.col_scope') }}</th>
                        <th class="px-3 py-2 text-center">{{ __('admin.backup.col_records') }}</th>
                        <th class="px-3 py-2">{{ __('admin.backup.col_created_by') }}</th>
                        <th class="px-3 py-2">{{ __('admin.backup.col_created_at') }}</th>
                        <th class="px-3 py-2">{{ __('admin.backup.col_checksum') }}</th>
                        <th class="px-3 py-2 text-center">{{ __('admin.backup.col_export') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-800 bg-white dark:bg-gray-900">
                    @foreach ($backups as $backup)
                        @php
                            $reasonLabel = match ($backup->reason) {
                                \App\Models\PriceEntryBackup::REASON_PRE_RESTORE => __('admin.backup.reason_pre_restore'),
                                \App\Models\PriceEntryBackup::REASON_SCHEDULED   => __('admin.backup.reason_scheduled'),
                                default                                           => __('admin.backup.reason_manual'),
                            };
                            $reasonClasses = match ($backup->reason) {
                                \App\Models\PriceEntryBackup::REASON_PRE_RESTORE => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                \App\Models\PriceEntryBackup::REASON_SCHEDULED   => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
                                default                                           => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
                            };
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors">
                            <td class="px-3 py-2 font-mono font-bold text-gray-900 dark:text-white" dir="ltr">
                                #{{ $backup->id }}
                            </td>
                            <td class="px-3 py-2 font-medium text-gray-900 dark:text-white">
                                {{ $backup->label }}
                            </td>
                            <td class="px-3 py-2">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $reasonClasses }}">
                                    {{ $reasonLabel }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-gray-700 dark:text-gray-300">
                                {{ $backup->scopeSummary() }}
                            </td>
                            <td class="px-3 py-2 text-center font-semibold text-gray-900 dark:text-white" dir="ltr">
                                {{ number_format($backup->records_count) }}
                            </td>
                            <td class="px-3 py-2 text-gray-700 dark:text-gray-300">
                                {{ $backup->creator?->name ?? __('admin.common.system') }}
                            </td>
                            <td class="px-3 py-2 text-gray-600 dark:text-gray-400 whitespace-nowrap" dir="ltr">
                                {{ $backup->created_at?->format('Y-m-d H:i') }}
                            </td>
                            <td class="px-3 py-2 font-mono text-[11px] text-gray-500 dark:text-gray-400" dir="ltr">
                                {{ substr((string) $backup->checksum, 0, 10) }}
                            </td>
                            <td class="px-3 py-2 text-center whitespace-nowrap">
                                <a
                                    href="{{ route('admin.price-entries.backups.export', $backup) }}"
                                    data-backup-export="{{ $backup->id }}"
                                    title="{{ __('admin.backup.btn_excel_title') }}"
                                    aria-label="{{ __('admin.backup.btn_excel_title') }}"
                                    class="admin-backup-export-btn"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="admin-backup-export-icon" aria-hidden="true">
                                        <path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z" />
                                        <path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z" />
                                    </svg>
                                    <span>{{ __('admin.backup.btn_excel') }}</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

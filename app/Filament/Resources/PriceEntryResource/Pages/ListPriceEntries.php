<?php

namespace App\Filament\Resources\PriceEntryResource\Pages;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Resources\PriceEntryResource;
use App\Models\Brand;
use App\Models\PriceEntryBackup;
use App\Policies\PriceEntryPolicy;
use App\Services\PriceEntryBackupService;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use App\Filament\Imports\PriceEntryImporter;
use Filament\Actions\ImportAction;
use Illuminate\Support\Facades\Storage;
use App\Exports\PriceEntryExcelExport;
use Filament\Notifications\Notification;
use Maatwebsite\Excel\Facades\Excel;

class ListPriceEntries extends ListRecords
{
    use InteractsWithExcelColumnFilters;

    protected static string $resource = PriceEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            Actions\Action::make('create_backup')
                ->label(__('admin.backup.action_backup'))
                ->icon('heroicon-o-archive-box-arrow-down')
                ->color('warning')
                ->visible(fn (): bool => PriceEntryPolicy::canCreateBackup(auth()->user()))
                ->modalHeading(__('admin.backup.create_heading'))
                ->modalDescription(fn (): string => auth()->user()?->hasRole('super_admin')
                    ? __('admin.backup.create_desc_full')
                    : __('admin.backup.create_desc_scoped'))
                ->modalSubmitActionLabel(__('admin.backup.create_submit'))
                ->form(function (): array {
                    $fields = [
                        Forms\Components\TextInput::make('label')
                            ->label(__('admin.backup.label_field'))
                            ->placeholder(__('admin.backup.label_ph'))
                            ->maxLength(255),
                    ];

                    if (auth()->user()?->hasRole('super_admin')) {
                        $fields[] = Forms\Components\Select::make('brand_ids')
                            ->label(__('admin.backup.scope_brands_field'))
                            ->helperText(__('admin.backup.scope_brands_helper'))
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->options(fn (): array => Brand::query()->orderBy('name')->pluck('name', 'id')->all());
                    }

                    return $fields;
                })
                ->action(function (array $data): void {
                    $user = auth()->user();
                    abort_unless(PriceEntryPolicy::canCreateBackup($user), 403);

                    $brandIds = null;
                    if ($user->hasRole('super_admin')) {
                        $selected = array_values(array_filter((array) ($data['brand_ids'] ?? []), fn ($v): bool => filled($v)));
                        $brandIds = empty($selected) ? null : array_map('intval', $selected);
                    }

                    $backup = app(PriceEntryBackupService::class)->createSnapshot(
                        actor: $user,
                        brandIds: $brandIds,
                        reason: PriceEntryBackup::REASON_MANUAL,
                        label: $data['label'] ?? null,
                    );

                    Notification::make()
                        ->title(__('admin.backup.created_title', ['id' => $backup->id]))
                        ->body(__('admin.backup.created_body', [
                            'count' => number_format($backup->records_count),
                            'scope' => $backup->scopeSummary(),
                        ]))
                        ->success()
                        ->send();
                }),

            Actions\Action::make('restore_backup')
                ->label(__('admin.backup.action_restore'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn (): bool => PriceEntryPolicy::canRestoreBackup(auth()->user()))
                ->modalHeading(__('admin.backup.restore_heading'))
                ->modalDescription(__('admin.backup.restore_desc'))
                ->modalWidth('4xl')
                ->modalSubmitActionLabel(__('admin.backup.restore_submit'))
                ->form(function (): array {
                    $backups = app(PriceEntryBackupService::class)->listAccessibleBackups(auth()->user(), 20);

                    $options = [];
                    foreach ($backups as $b) {
                        $options[$b->id] = __('admin.backup.option_summary', [
                            'id'    => $b->id,
                            'label' => $b->label,
                            'count' => number_format($b->records_count),
                            'date'  => $b->created_at?->format('Y-m-d H:i') ?? '—',
                            'scope' => $b->scopeSummary(),
                        ]);
                    }

                    return [
                        Forms\Components\Placeholder::make('snapshots_preview')
                            ->label(__('admin.backup.recent_snapshots'))
                            ->content(fn (): HtmlString => new HtmlString(
                                view('filament.resources.price-entries.backups-list', [
                                    'backups' => $backups,
                                ])->render()
                            )),

                        Forms\Components\Select::make('backup_id')
                            ->label(__('admin.backup.select_backup'))
                            ->placeholder(__('admin.backup.select_backup_ph'))
                            ->options($options)
                            ->searchable()
                            ->required()
                            ->disabled(empty($options)),

                        Forms\Components\Checkbox::make('confirm_restore')
                            ->label(__('admin.backup.confirm_restore'))
                            ->accepted()
                            ->required(),
                    ];
                })
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $backup = PriceEntryBackup::find($data['backup_id'] ?? null);

                    if (! $backup) {
                        Notification::make()
                            ->title(__('admin.backup.not_found'))
                            ->danger()
                            ->send();

                        return;
                    }

                    abort_unless(PriceEntryPolicy::canRestoreBackup($user, $backup), 403);

                    $result = app(PriceEntryBackupService::class)->restoreSnapshot($backup, $user);

                    Notification::make()
                        ->title(__('admin.backup.restored_title', ['id' => $backup->id]))
                        ->body(__('admin.backup.restored_body', [
                            'restored'  => number_format($result['restored']),
                            'created'   => number_format($result['created']),
                            'updated'   => number_format($result['updated']),
                            'deleted'   => number_format($result['deleted']),
                            'safety_id' => $result['safety_backup']->id,
                        ]))
                        ->success()
                        ->send();
                }),

            Actions\Action::make('custom_export')
                ->label(__('admin.price_entry.export_dynamic_list'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->action(function () {
                    return Excel::download(new \App\Exports\DynamicPriceListExport(), 'price_list_'.now()->format('Y-m-d').'.xlsx');
                }),
            Actions\Action::make('export_global_history')
                ->label(__('admin.price_entry.export_price_history'))
                ->icon('heroicon-m-document-arrow-down')
                ->color('gray')
                ->modalHeading(__('admin.price_entry.export_price_history'))
                ->modalDescription(__('admin.price_entry.export_history_desc'))
                ->modalSubmitActionLabel(__('admin.price_entry.export_btn'))
                ->form([
                    \Filament\Forms\Components\DatePicker::make('start_date')
                        ->label(__('admin.price_entry.from_date'))
                        ->default(now()->toDateString())
                        ->maxDate(now())
                        ->required()
                        ->live(),
                    \Filament\Forms\Components\DatePicker::make('end_date')
                        ->label(__('admin.price_entry.to_date'))
                        ->default(now()->toDateString())
                        ->maxDate(now())
                        ->required()
                        ->afterOrEqual('start_date'),
                ])
                ->action(function (array $data) {
                    return Excel::download(
                        new \App\Exports\GlobalPriceHistoryExport($data['start_date'], $data['end_date']),
                        'price_history_' . $data['start_date'] . '_to_' . $data['end_date'] . '.xlsx'
                    );
                }),

            Actions\Action::make('manage_bulk_offers')
                ->label(__('admin.nav.bulk_offers'))
                ->icon('heroicon-m-ticket')
                ->color('info')
                ->visible(fn (): bool => auth()->user()?->hasRole('super_admin') || (bool) auth()->user()?->can('ViewAny:BulkOffer'))
                ->url(\App\Filament\Resources\BulkOfferResource::getUrl('index')),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.price_entry.tab_all')),
            'requires_review' => Tab::make(__('admin.price_entry.tab_requires_review'))
                ->modifyQueryUsing(fn (Builder $query): Builder => PriceEntryResource::applyConflictConstraint($query, true)),
        ];
    }
}

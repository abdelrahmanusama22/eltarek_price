<?php

namespace App\Filament\Pages;

use App\Models\SystemSetting;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;

class SystemSettingsPage extends Page
{
    use HasPageShield;

    protected string $view = 'filament.pages.system-settings-page';

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-cog-6-tooth';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.portal_settings');
    }

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return __('admin.nav.portal_settings_title');
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.administration');
    }

    public static function getNavigationSort(): ?int
    {
        return 99;
    }



    // -------------------------------------------------------------------------
    // Form State (bound to component properties via Livewire)
    // -------------------------------------------------------------------------

    public bool $show_official_price      = true;
    public bool $show_max_selling_price   = true;
    public bool $show_execution_price     = true;
    public bool $show_3m_protection_price = true;
    public bool $show_total_calculation   = true;
    public bool $show_availability_status = true;
    public bool $show_special_offers      = true;

    public function mount(): void
    {
        $settings = SystemSetting::getSalesPortalSettings();

        $this->show_official_price      = (bool) ($settings['show_official_price']      ?? true);
        $this->show_max_selling_price   = (bool) ($settings['show_max_selling_price']   ?? true);
        $this->show_execution_price     = (bool) ($settings['show_execution_price']     ?? true);
        $this->show_3m_protection_price = (bool) ($settings['show_3m_protection_price'] ?? true);
        $this->show_total_calculation   = (bool) ($settings['show_total_calculation']   ?? true);
        $this->show_availability_status = (bool) ($settings['show_availability_status'] ?? true);
        $this->show_special_offers      = (bool) ($settings['show_special_offers']      ?? true);
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                \Filament\Schemas\Components\Section::make(__('admin.settings.sec_heading'))
                    ->description(__('admin.settings.sec_desc'))
                    ->schema([
                        \Filament\Forms\Components\Toggle::make('show_official_price')
                            ->label(__('admin.settings.show_official'))
                            ->helperText(__('admin.settings.show_official_help'))
                            ->inline(false),

                        \Filament\Forms\Components\Toggle::make('show_max_selling_price')
                            ->label(__('admin.settings.show_max'))
                            ->helperText(__('admin.settings.show_max_help'))
                            ->inline(false),

                        \Filament\Forms\Components\Toggle::make('show_execution_price')
                            ->label(__('admin.settings.show_exec'))
                            ->helperText(__('admin.settings.show_exec_help'))
                            ->inline(false),

                        \Filament\Forms\Components\Toggle::make('show_3m_protection_price')
                            ->label(__('admin.settings.show_3m'))
                            ->helperText(__('admin.settings.show_3m_help'))
                            ->inline(false),

                        \Filament\Forms\Components\Toggle::make('show_total_calculation')
                            ->label(__('admin.settings.show_total'))
                            ->helperText(__('admin.settings.show_total_help'))
                            ->inline(false),

                        \Filament\Forms\Components\Toggle::make('show_availability_status')
                            ->label(__('admin.settings.show_availability'))
                            ->helperText(__('admin.settings.show_avail_help'))
                            ->inline(false),

                        \Filament\Forms\Components\Toggle::make('show_special_offers')
                            ->label(__('admin.settings.show_offers'))
                            ->helperText(__('admin.settings.show_offers_help'))
                            ->inline(false),
                    ])->columns(3),
            ])
            ->statePath('');  // Binds directly to public component properties
    }

    public function save(): void
    {
        SystemSetting::updateOrCreate(
            ['key' => 'sales_portal_settings'],
            [
                'payload' => [
                    'show_official_price'        => $this->show_official_price,
                    'show_max_selling_price'     => $this->show_max_selling_price,
                    'show_execution_price'       => $this->show_execution_price,
                    'show_3m_protection_price'   => $this->show_3m_protection_price,
                    'show_total_calculation'     => $this->show_total_calculation,
                    'show_availability_status'   => $this->show_availability_status,
                    'show_special_offers'        => $this->show_special_offers,
                ],
            ]
        );

        SystemSetting::clearSalesPortalSettingsCache();

        Notification::make()
            ->title(__('admin.settings.saved_notif'))
            ->success()
            ->send();
    }

    protected function getFormActions(): array
    {
        return [
            \Filament\Actions\Action::make('save')
                ->label(__('admin.settings.save_btn'))
                ->submit('save'),
        ];
    }
}

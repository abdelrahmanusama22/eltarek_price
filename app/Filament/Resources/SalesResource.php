<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesResource\Pages;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\Branch;
use App\Models\SalesUser;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\HtmlString;
use Filament\Notifications\Notification;

class SalesResource extends Resource
{
    protected static ?string $model = SalesUser::class;

    protected static ?string $slug = 'sales';

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-presentation-chart-line';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.administration');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.sales_reps');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.sales_rep');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.sales_reps');
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Schemas\Components\Section::make(__('admin.sales_user.sec_details'))->schema([
                Forms\Components\TextInput::make('name')
                    ->label(__('admin.common.name'))
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('email')
                    ->label(__('admin.common.email'))
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => __('admin.sales_user.email_unique'),
                        'email'  => __('admin.sales_user.email_invalid'),
                    ])
                    ->maxLength(255),

                Forms\Components\TextInput::make('username')
                    ->label(__('admin.common.username'))
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => __('admin.sales_user.username_unique'),
                    ])
                    ->maxLength(255),

                Forms\Components\TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->dehydrateStateUsing(fn (string $state) => Hash::make($state))
                    ->label(fn (string $operation) => $operation === 'create' ? __('admin.common.password') : __('admin.common.new_password')),

                Forms\Components\TextInput::make('phone')
                    ->label(__('admin.common.phone'))
                    ->tel()
                    ->maxLength(20),

                Forms\Components\Select::make('branch_id')
                    ->label(__('admin.sales_user.branch'))
                    ->relationship('branch', 'name')
                    ->searchable()
                    ->preload(),

                Forms\Components\Toggle::make('is_approved')
                    ->label(__('admin.sales_user.approved'))
                    ->default(false),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.common.name'),
                        'name',
                        ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'sales_users.name'),
                    ))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.common.email'),
                        'email',
                        ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'sales_users.email'),
                        wide: true,
                    ))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('phone')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.common.phone'),
                        'phone',
                        ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'sales_users.phone'),
                    ))
                    ->searchable(),

                Tables\Columns\TextColumn::make('branch.name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.sales_user.branch'),
                        'branch',
                        ExcelColumnFilter::distinctRelationOptions(static::getEloquentQuery(), 'sales_users.branch_id', Branch::class),
                    ))
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_approved')
                    ->boolean()
                    ->label(fn (): HtmlString => ExcelColumnFilter::ternaryLabel(
                        __('admin.sales_user.approved'),
                        'is_approved',
                        __('admin.sales_user.approved_only'),
                        __('admin.sales_user.pending_only'),
                    ))
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ExcelColumnFilter::selectFilter(
                    'name',
                    __('admin.common.name'),
                    'sales_users.name',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'sales_users.name'),
                ),

                ExcelColumnFilter::selectFilter(
                    'email',
                    __('admin.common.email'),
                    'sales_users.email',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'sales_users.email'),
                ),

                ExcelColumnFilter::selectFilter(
                    'phone',
                    __('admin.common.phone'),
                    'sales_users.phone',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(static::getEloquentQuery(), 'sales_users.phone'),
                ),

                ExcelColumnFilter::selectFilter(
                    'branch',
                    __('admin.sales_user.branch'),
                    'sales_users.branch_id',
                    fn (): array => ExcelColumnFilter::distinctRelationOptions(static::getEloquentQuery(), 'sales_users.branch_id', Branch::class),
                ),

                Tables\Filters\TernaryFilter::make('is_approved')
                    ->label(__('admin.sales_user.approval_status'))
                    ->placeholder(__('admin.excel_filter.all_entries'))
                    ->trueLabel(__('admin.sales_user.approved_only'))
                    ->falseLabel(__('admin.sales_user.pending_only'))
                    ->boolean(),
            ], layout: FiltersLayout::Hidden)
            ->actions([
                Action::make('approve')
                    ->label(__('admin.sales_user.approve'))
                    ->action(function (SalesUser $record) {
                        abort_unless((bool) auth()->user()?->can('update', $record), 403);
                        $record->forceFill(['is_approved' => true])->save();
                        Notification::make()
                            ->title(__('admin.sales_user.approved_notif'))
                            ->success()
                            ->send();
                    })
                    ->requiresConfirmation()
                    ->visible(fn (SalesUser $record): bool => ! (bool) $record->is_approved && (bool) auth()->user()?->can('update', $record))
                    ->color('success')
                    ->icon('heroicon-o-check-circle'),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListSales::route('/'),
            'create' => Pages\CreateSales::route('/create'),
            'edit'   => Pages\EditSales::route('/{record}/edit'),
        ];
    }
}
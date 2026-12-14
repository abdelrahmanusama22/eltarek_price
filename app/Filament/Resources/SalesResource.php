<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesResource\Pages;
use App\Models\SalesUser;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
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
                    ->label(__('admin.common.name'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->label(__('admin.common.email'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('phone')
                    ->label(__('admin.common.phone'))
                    ->searchable(),

                Tables\Columns\TextColumn::make('branch.name')
                    ->label(__('admin.sales_user.branch'))
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_approved')
                    ->boolean()
                    ->label(__('admin.sales_user.approved'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_approved')
                    ->label(__('admin.sales_user.approval_status'))
                    ->boolean(),
            ])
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
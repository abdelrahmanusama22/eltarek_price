<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Brand;
use App\Models\User;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Illuminate\Support\Facades\Hash;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-users';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.administration');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.users');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.users');
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }


    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Schemas\Components\Section::make(__('admin.user.sec_details'))->schema([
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
                        'unique' => __('admin.user.email_unique'),
                        'email'  => __('admin.user.email_invalid'),
                    ])
                    ->maxLength(255),

                Forms\Components\TextInput::make('username')
                    ->label(__('admin.common.username'))
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => __('admin.user.username_unique'),
                    ])
                    ->maxLength(255),

                Forms\Components\TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->dehydrateStateUsing(fn (string $state) => Hash::make($state))
                    ->label(fn (string $operation) => $operation === 'create' ? __('admin.common.password') : __('admin.common.new_password')),

                Forms\Components\Select::make('roles')
                    ->label(__('admin.user.roles'))
                    ->relationship(
                        name: 'roles',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => auth()->user()?->hasRole('super_admin')
                            ? $query
                            : $query->where('name', '!=', 'super_admin'),
                    )
                    ->saveRelationshipsUsing(function (User $record, $state): void {
                        $roleIds = array_values(array_filter((array) $state));

                        // Server-side guard: non-super_admin cannot assign or revoke super_admin
                        if (! auth()->user()?->hasRole('super_admin')) {
                            $superAdminRoleId = \Spatie\Permission\Models\Role::where('name', 'super_admin')->value('id');
                            if ($superAdminRoleId !== null && in_array((int) $superAdminRoleId, array_map('intval', $roleIds), true)) {
                                abort(403, __('admin.user.super_admin_forbidden'));
                            }
                        }

                        $record->roles()->sync($roleIds);
                    })
                    ->multiple()
                    ->preload()
                    ->required()
                    ->native(false)
                    ->live(),

                Forms\Components\Toggle::make('all_brands')
                    ->label(__('admin.user.all_brands'))
                    ->helperText(fn (): string => auth()->user()?->hasRole('super_admin')
                        ? __('admin.user.all_brands_helper_sa')
                        : __('admin.user.all_brands_helper_non'))
                    ->disabled(fn (): bool => ! (bool) auth()->user()?->hasRole('super_admin'))
                    ->dehydrated(fn (): bool => (bool) auth()->user()?->hasRole('super_admin'))
                    ->default(false)
                    ->live()
                    ->columnSpanFull(),

                Forms\Components\Select::make('brands')
                    ->relationship('brands', 'name')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->label(__('admin.user.assigned_brands'))
                    ->disabled(fn (Get $get): bool => (bool) $get('all_brands'))
                    ->helperText(fn (Get $get): string => (bool) $get('all_brands')
                        ? __('admin.user.assigned_all_active')
                        : __('admin.user.assigned_helper'))
                    ->hintActions([
                        Actions\Action::make('select_all_brands')
                            ->label(__('admin.user.select_all_brands'))
                            ->icon('heroicon-m-check-circle')
                            ->color('primary')
                            ->hidden(fn (Get $get): bool => (bool) $get('all_brands'))
                            ->action(function (Set $set): void {
                                $set('brands', Brand::query()->pluck('id')->map(fn ($id): string => (string) $id)->all());
                            }),
                        Actions\Action::make('clear_all_brands')
                            ->label(__('admin.user.clear_all_brands'))
                            ->icon('heroicon-m-x-circle')
                            ->color('gray')
                            ->hidden(fn (Get $get): bool => (bool) $get('all_brands') || empty($get('brands')))
                            ->action(function (Set $set): void {
                                $set('brands', []);
                            }),
                    ])
                    ->columnSpanFull(),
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

                Tables\Columns\TextColumn::make('username')
                    ->label(__('admin.common.username'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('roles.name')
                    ->label(__('admin.user.roles'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'super_admin'   => 'danger',
                        'Brand Manager' => 'warning',
                        'sales'         => 'success',
                        default         => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'super_admin'   => __('admin.user.role_super_admin'),
                        'Brand Manager' => __('admin.user.role_brand_manager'),
                        'sales'         => __('admin.user.role_sales'),
                        default         => str($state)->title(),
                    }),

                Tables\Columns\TextColumn::make('authorized_brands_display')
                    ->label(__('admin.user.authorized_brands'))
                    ->badge()
                    ->getStateUsing(function (User $record): array {
                        if ($record->hasAllBrandsAccess()) {
                            return [__('admin.user.all_brands_badge')];
                        }

                        return $record->brands->pluck('name')->all();
                    })
                    ->color(fn (string $state): string => $state === __('admin.user.all_brands_badge') ? 'success' : 'primary'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('admin.common.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')
                    ->label(__('admin.user.roles'))
                    ->relationship('roles', 'name'),
            ])
            ->actions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit'   => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}

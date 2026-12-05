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
        return 'Administration';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }


    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Schemas\Components\Section::make('User Details')->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => 'البريد الإلكتروني مسجّل بالفعل لحساب آخر.',
                        'email'  => 'يرجى إدخال بريد إلكتروني صحيح.',
                    ])
                    ->maxLength(255),

                Forms\Components\TextInput::make('username')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => 'اسم المستخدم مستخدم بالفعل لحساب آخر، يرجى اختيار اسم مختلف.',
                    ])
                    ->maxLength(255),

                Forms\Components\TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->dehydrateStateUsing(fn (string $state) => Hash::make($state))
                    ->label(fn (string $operation) => $operation === 'create' ? 'Password' : 'New Password (leave blank to keep current)'),

                Forms\Components\Select::make('roles')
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
                                abort(403, 'غير مصرّح بتعيين دور مدير النظام (Super Admin).');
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
                    ->label('All Brands (كل الماركات)')
                    ->helperText(fn (): string => auth()->user()?->hasRole('super_admin')
                        ? 'تفعيل صلاحية الوصول لجميع الماركات الحالية والمستقبلية تلقائياً بدون الحاجة لاختيار كل ماركة على حدة.'
                        : 'صلاحية تفعيل الوصول لكل الماركات مقتصرة على مدير النظام (Super Admin) فقط.')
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
                    ->label('Assigned Brands (الماركات المحددة)')
                    ->disabled(fn (Get $get): bool => (bool) $get('all_brands'))
                    ->helperText(fn (Get $get): string => (bool) $get('all_brands')
                        ? 'تم تفعيل الوصول لكل الماركات (All Brands).'
                        : 'اختر الماركات المسموح بها، أو استخدم "تحديد الكل" لتحديد جميع الماركات الحالية دفعة واحدة.')
                    ->hintActions([
                        Actions\Action::make('select_all_brands')
                            ->label('تحديد الكل (Select All)')
                            ->icon('heroicon-m-check-circle')
                            ->color('primary')
                            ->hidden(fn (Get $get): bool => (bool) $get('all_brands'))
                            ->action(function (Set $set): void {
                                $set('brands', Brand::query()->pluck('id')->map(fn ($id): string => (string) $id)->all());
                            }),
                        Actions\Action::make('clear_all_brands')
                            ->label('مسح الكل (Clear)')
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
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('username')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('roles.name')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'super_admin'   => 'danger',
                        'Brand Manager' => 'warning',
                        'sales'         => 'success',
                        default         => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'super_admin'   => 'Super Admin',
                        'Brand Manager' => 'Brand Manager',
                        'sales'         => 'Sales Rep',
                        default         => str($state)->title(),
                    }),

                Tables\Columns\TextColumn::make('authorized_brands_display')
                    ->label('Authorized Brands')
                    ->badge()
                    ->getStateUsing(function (User $record): array {
                        if ($record->hasAllBrandsAccess()) {
                            return ['All Brands (كل الماركات)'];
                        }

                        return $record->brands->pluck('name')->all();
                    })
                    ->color(fn (string $state): string => $state === 'All Brands (كل الماركات)' ? 'success' : 'primary'),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')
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

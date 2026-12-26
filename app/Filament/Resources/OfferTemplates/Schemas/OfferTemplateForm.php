<?php

namespace App\Filament\Resources\OfferTemplates\Schemas;

use Filament\Schemas\Schema;

class OfferTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                \Filament\Forms\Components\TextInput::make('name')
                    ->label(__('admin.offer_template.name'))
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, callable $set) => $set('slug', \Illuminate\Support\Str::slug($state))),
                \Filament\Forms\Components\TextInput::make('slug')
                    ->label(__('admin.offer_template.slug'))
                    ->required()
                    ->disabled()
                    ->dehydrated()
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => __('admin.offer_template.slug_unique'),
                    ]),
                \Filament\Forms\Components\Select::make('offer_type')
                    ->label(__('admin.offer_template.offer_type'))
                    ->options([
                        'percentage' => __('admin.offer_type.percentage'),
                        'fixed'      => __('admin.offer_type.fixed'),
                    ])
                    ->required(),
                \Filament\Forms\Components\Select::make('price_basis')
                    ->label(__('admin.offer_template.price_basis'))
                    ->options([
                        \App\Models\PriceEntry::OFFER_BASIS_EXECUTION => __('admin.offer_basis.execution_price'),
                        \App\Models\PriceEntry::OFFER_BASIS_OFFICIAL  => __('admin.offer_basis.official_price'),
                    ])
                    ->default(\App\Models\PriceEntry::OFFER_BASIS_EXECUTION)
                    ->required()
                    ->native(false),
                \Filament\Forms\Components\TextInput::make('value')
                    ->label(__('admin.offer_template.value'))
                    ->required()
                    ->numeric(),
                \Filament\Forms\Components\Toggle::make('is_active')
                    ->label(__('admin.offer_template.is_active'))
                    ->default(true),
                \Filament\Forms\Components\Toggle::make('is_published_to_sales')
                    ->label(__('admin.offer_visibility.publish_toggle'))
                    ->helperText(__('admin.offer_visibility.publish_helper'))
                    ->default(true),
            ]);
    }
}

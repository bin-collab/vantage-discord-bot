<?php

namespace App\Filament\Resources\AiSettings;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\AiSettings\Pages\EditAiSetting;
use App\Filament\Resources\AiSettings\Pages\ListAiSettings;
use App\Models\AiSetting;
use App\Models\TicketCategory;
use App\Services\AI\LlmClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;
use UnitEnum;

class AiSettingResource extends Resource
{
    protected static ?string $model = AiSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::AiFaq;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('ai.setting.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('ai.setting.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ai.setting.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('ai.setting.sections.provider'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('provider_name')
                            ->label(__('ai.setting.fields.provider_name'))
                            ->required()
                            ->maxLength(64),
                        TextInput::make('base_url')
                            ->label(__('ai.setting.fields.base_url'))
                            ->url()
                            ->required(),
                        TextInput::make('model')
                            ->label(__('ai.setting.fields.model'))
                            ->required()
                            ->maxLength(128),
                        TextInput::make('api_key_encrypted')
                            ->label(__('ai.setting.fields.api_key'))
                            ->password()
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Toggle::make('is_enabled')
                            ->label(__('ai.setting.fields.is_enabled'))
                            ->default(true),
                        Textarea::make('system_prompt')
                            ->label(__('ai.setting.fields.system_prompt'))
                            ->columnSpanFull()
                            ->rows(4),
                    ]),
                Section::make(__('ai.setting.sections.guard_rules'))
                    ->description(__('ai.setting.sections.guard_rules_desc'))
                    ->schema([
                        Toggle::make('faq_guard_rules.enable_investment_refusal')
                            ->label(__('ai.setting.fields.enable_investment_refusal'))
                            ->default(true),
                        Textarea::make('faq_guard_rules.investment_keywords')
                            ->label(__('ai.setting.fields.investment_keywords'))
                            ->rows(2)
                            ->placeholder(__('ai.setting.fields.investment_keywords_placeholder')),
                        Toggle::make('faq_guard_rules.enable_account_escalation')
                            ->label(__('ai.setting.fields.enable_account_escalation'))
                            ->default(true),
                        Repeater::make('faq_guard_rules.escalation_rules')
                            ->label(__('ai.setting.fields.escalation_rules'))
                            ->columns(2)
                            ->schema([
                                Select::make('category_code')
                                    ->label(__('ai.setting.fields.category_code'))
                                    ->options(fn (): array => TicketCategory::query()
                                        ->where('is_active', true)
                                        ->pluck('name', 'code')
                                        ->all())
                                    ->searchable()
                                    ->required(),
                                TextInput::make('keywords')
                                    ->label(__('ai.setting.fields.escalation_keywords'))
                                    ->placeholder(__('ai.setting.fields.escalation_keywords_placeholder'))
                                    ->required(),
                            ])
                            ->defaultItems(0),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider_name')
                    ->label(__('ai.setting.fields.provider_short')),
                TextColumn::make('base_url')
                    ->label(__('ai.setting.fields.base_url_short')),
                TextColumn::make('model')
                    ->label(__('ai.setting.fields.current_model'))
                    ->badge(),
                IconColumn::make('api_key_encrypted')
                    ->label(__('ai.setting.fields.has_api_key'))
                    ->boolean()
                    ->getStateUsing(fn (AiSetting $record): bool => filled($record->api_key_encrypted) || filled(config('ai.api_key'))),
                IconColumn::make('is_enabled')
                    ->label(__('ai.setting.fields.enabled_short'))
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('testConnection')
                    ->label(__('ai.setting.actions.test_connection'))
                    ->icon(Heroicon::OutlinedBolt)
                    ->action(function (): void {
                        try {
                            $res = app(LlmClient::class)->chat([
                                ['role' => 'user', 'content' => 'Reply with OK only.'],
                            ], 'Reply with OK.');
                            Notification::make()
                                ->title(__('ai.setting.notifications.test_success', ['model' => $res['model']]))
                                ->body($res['content'])
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title(__('ai.setting.notifications.test_failed'))
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiSettings::route('/'),
            'edit' => EditAiSetting::route('/{record}/edit'),
        ];
    }
}

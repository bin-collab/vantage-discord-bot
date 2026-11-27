<?php

namespace App\Filament\Resources\AiSettings;

use App\Filament\Resources\AiSettings\Pages\EditAiSetting;
use App\Filament\Resources\AiSettings\Pages\ListAiSettings;
use App\Models\AiSetting;
use App\Services\AI\LlmClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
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

    protected static string|UnitEnum|null $navigationGroup = 'AI 助理与 FAQ';

    protected static ?string $navigationLabel = 'AI 模型配置';

    protected static ?string $modelLabel = 'AI 配置';

    protected static ?string $pluralModelLabel = 'AI 模型配置';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('OpenAI 兼容接口配置')
                    ->columns(2)
                    ->schema([
                        TextInput::make('provider_name')
                            ->label('服务商名称')
                            ->required()
                            ->maxLength(64),
                        TextInput::make('base_url')
                            ->label('API Base URL')
                            ->url()
                            ->required(),
                        TextInput::make('model')
                            ->label('模型名称')
                            ->required()
                            ->maxLength(128),
                        TextInput::make('api_key_encrypted')
                            ->label('API Key (加密保存，留空表示沿用现有/环境变量密钥)')
                            ->password()
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Toggle::make('is_enabled')
                            ->label('启用 AI 生成回复')
                            ->default(true),
                        Textarea::make('system_prompt')
                            ->label('系统提示词 (合规约束)')
                            ->columnSpanFull()
                            ->rows(4),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider_name')
                    ->label('服务商'),
                TextColumn::make('base_url')
                    ->label('Base URL'),
                TextColumn::make('model')
                    ->label('当前模型')
                    ->badge(),
                IconColumn::make('api_key_encrypted')
                    ->label('独立密钥')
                    ->boolean()
                    ->getStateUsing(fn (AiSetting $record): bool => filled($record->api_key_encrypted) || filled(config('ai.api_key'))),
                IconColumn::make('is_enabled')
                    ->label('启用')
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('testConnection')
                    ->label('测试连通性')
                    ->icon(Heroicon::OutlinedBolt)
                    ->action(function (): void {
                        try {
                            $res = app(LlmClient::class)->chat([
                                ['role' => 'user', 'content' => 'Reply with OK only.'],
                            ], 'Reply with OK.');
                            Notification::make()
                                ->title("连接成功（模型：{$res['model']}）")
                                ->body($res['content'])
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('连接测试失败')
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

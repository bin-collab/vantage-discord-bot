<?php

namespace App\Filament\Resources\MessageTemplates;

use App\Filament\Resources\MessageTemplates\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\EditMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Models\MessageTemplate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class MessageTemplateResource extends Resource
{
    protected static ?string $model = MessageTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = '内容与活动运营';

    protected static ?string $navigationLabel = '消息模板';

    protected static ?string $modelLabel = '消息模板';

    protected static ?string $pluralModelLabel = '消息模板';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('模板定义')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('模板名称')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('模板代码')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(64),
                        Select::make('category')
                            ->label('分类')
                            ->options([
                                'announcement' => '置顶公告 / 最新消息',
                                'marketing' => '营销素材通知',
                                'webinar' => '网络研讨会通知',
                                'maintenance' => '系统维护通知',
                            ])
                            ->default('announcement')
                            ->required(),
                        Textarea::make('content')
                            ->label('正文内容 (支持 Discord Markdown)')
                            ->required()
                            ->columnSpanFull()
                            ->rows(5),
                    ]),
                Section::make('可选 Discord Embed 卡片')
                    ->columns(2)
                    ->schema([
                        TextInput::make('embed_json.title')
                            ->label('卡片标题'),
                        TextInput::make('embed_json.url')
                            ->label('跳转链接 (URL)')
                            ->url(),
                        Textarea::make('embed_json.description')
                            ->label('卡片描述')
                            ->columnSpanFull()
                            ->rows(3),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('模板名称')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label('代码')
                    ->badge(),
                TextColumn::make('category')
                    ->label('分类')
                    ->badge(),
                TextColumn::make('updated_at')
                    ->label('更新时间')
                    ->dateTime('Y-m-d H:i'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageTemplates::route('/'),
            'create' => CreateMessageTemplate::route('/create'),
            'edit' => EditMessageTemplate::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Resources\TicketCategories;

use App\Enums\AdminNavigationGroup;
use App\Enums\TicketPriority;
use App\Filament\Resources\TicketCategories\Pages\CreateTicketCategory;
use App\Filament\Resources\TicketCategories\Pages\EditTicketCategory;
use App\Filament\Resources\TicketCategories\Pages\ListTicketCategories;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\TicketCategory;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TicketCategoryResource extends Resource
{
    protected static ?string $model = TicketCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Tickets;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('tickets.category.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('tickets.category.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tickets.category.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('tickets.category.sections.config'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('tickets.category.fields.name'))
                            ->required()
                            ->maxLength(255),
                        Select::make('default_priority')
                            ->label(__('tickets.category.fields.default_priority'))
                            ->options(collect(TicketPriority::cases())->mapWithKeys(
                                fn (TicketPriority $priority): array => [$priority->value => $priority->label()],
                            ))
                            ->default(TicketPriority::Normal->value)
                            ->required(),
                        Select::make('default_channel_id')
                            ->label(__('tickets.category.fields.default_channel_optional'))
                            ->helperText(__('tickets.category.fields.default_channel_help'))
                            ->options(function (): array {
                                $activeServerId = DiscordServer::query()->where('is_active', true)->value('id');

                                return DiscordChannel::query()
                                    ->when($activeServerId !== null, fn ($query) => $query->where('server_id', $activeServerId))
                                    ->where('is_active', true)
                                    ->whereIn('channel_type', ['text', 'announcement'])
                                    ->orderBy('position')
                                    ->orderBy('name')
                                    ->pluck('name', 'channel_id')
                                    ->map(fn (string $name): string => "#{$name}")
                                    ->all();
                            })
                            ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                            ->searchable()
                            ->nullable(),
                        Select::make('default_assignee_id')
                            ->label(__('tickets.category.fields.default_assignee_optional'))
                            ->helperText(__('tickets.category.fields.default_assignee_help'))
                            ->options(fn ($get): array => TicketResource::assignableStaffOptions((bool) $get('is_compliance_only')))
                            ->searchable()
                            ->nullable(),
                        Toggle::make('is_compliance_only')
                            ->label(__('tickets.category.fields.is_compliance_only'))
                            ->helperText(__('tickets.category.fields.is_compliance_only_help'))
                            ->live()
                            ->afterStateUpdated(function (bool $state, callable $get, callable $set): void {
                                $assigneeId = $get('default_assignee_id');
                                if (! filled($assigneeId)) {
                                    return;
                                }

                                $assignee = User::query()
                                    ->with('roles.permissions:id,slug')
                                    ->find($assigneeId);
                                $requiredPermission = $state ? 'compliance.manage' : 'tickets.manage';

                                if ($assignee === null || ! $assignee->hasPermission($requiredPermission)) {
                                    $set('default_assignee_id', null);
                                }
                            }),
                        Toggle::make('is_active')
                            ->label(__('tickets.category.fields.is_active'))
                            ->default(true),
                        Textarea::make('description')
                            ->label(__('tickets.category.fields.description'))
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('tickets.category.fields.name'))
                    ->searchable(),
                TextColumn::make('default_priority')
                    ->label(__('tickets.category.fields.default_priority'))
                    ->badge()
                    ->formatStateUsing(fn (TicketPriority $state): string => $state->label())
                    ->color(fn (TicketPriority $state): string => $state->color()),
                TextColumn::make('defaultChannel.name')
                    ->label(__('tickets.category.fields.default_channel'))
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? "#{$state}" : '-')
                    ->placeholder('-'),
                TextColumn::make('defaultAssignee.name')
                    ->label(__('tickets.category.fields.default_assignee'))
                    ->placeholder(__('tickets.category.fields.unset')),
                IconColumn::make('is_compliance_only')
                    ->label(__('tickets.category.fields.compliance_isolation'))
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label(__('tickets.category.fields.is_active'))
                    ->boolean(),
            ])
            ->recordActions([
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
            'index' => ListTicketCategories::route('/'),
            'create' => CreateTicketCategory::route('/create'),
            'edit' => EditTicketCategory::route('/{record}/edit'),
        ];
    }
}

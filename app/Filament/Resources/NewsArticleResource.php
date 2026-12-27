<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NewsArticleResource\Pages;
use App\Models\NewsArticle;
use App\Models\NewsTag;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

class NewsArticleResource extends Resource
{
    protected static ?string $model = NewsArticle::class;

    protected static ?string $navigationIcon = 'heroicon-o-newspaper';
    protected static ?string $navigationGroup = 'News';
    protected static ?string $navigationLabel = 'News';
    protected static ?string $modelLabel = 'news article';
    protected static ?string $pluralModelLabel = 'news';
    protected static ?string $recordTitleAttribute = 'title';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        // A public article cannot lose these fields
        $live = fn (?NewsArticle $record): bool => $record?->status === NewsArticle::PUBLISHED;
        // The rich text editor would drop tables and images, so such texts are edited as HTML
        $asHtml = fn (?NewsArticle $record): bool => (bool) preg_match('/<(table|img|figure)\b/', (string) $record?->content);

        return $form->schema([
            Section::make('Content')
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull()
                        ->live(onBlur: true)
                        ->afterStateUpdated(function ($state, callable $set, ?NewsArticle $record) {
                            if (! $record) {
                                $set('slug', Str::slug($state));
                            }
                        }),
                    TextInput::make('slug')
                        ->required()
                        ->alphaDash()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255)
                        ->helperText('After a change, the old address redirects to the new one.'),
                    Select::make('news_category_id')
                        ->label('Category')
                        ->relationship('category', 'name')
                        ->preload()
                        ->searchable()
                        ->required($live),
                    TextInput::make('city')
                        ->maxLength(100)
                        ->helperText('Only when the news is about one city.'),
                    Select::make('tags')
                        ->relationship('tags', 'name')
                        ->multiple()
                        ->preload()
                        ->createOptionForm([TextInput::make('name')->required()->maxLength(100)])
                        ->createOptionUsing(fn (array $data) => NewsTag::idsFor([$data['name']])[0] ?? null),
                    Textarea::make('summary')
                        ->rows(3)
                        ->maxLength(500)
                        ->columnSpanFull()
                        ->required($live)
                        ->helperText('The intro under the title, also used in lists.'),
                    RichEditor::make('content')
                        ->columnSpanFull()
                        ->disableToolbarButtons(['attachFiles', 'codeBlock'])
                        ->required($live)
                        ->hidden($asHtml),
                    Textarea::make('content')
                        ->label('Content (HTML, because it has a table or an image)')
                        ->rows(20)
                        ->columnSpanFull()
                        ->required($live)
                        ->visible($asHtml),
                    Textarea::make('correction_note')
                        ->rows(2)
                        ->columnSpanFull()
                        ->helperText('Shown to readers when a mistake was corrected.'),
                ]),

            Section::make('Answers for search and AI (AEO)')
                ->collapsible()
                ->schema([
                    Textarea::make('answer')
                        ->rows(3)
                        ->maxLength(1000)
                        ->required($live)
                        ->helperText('What happened, where, when and for whom, in 25 to 60 words. It must make sense on its own.'),
                    Repeater::make('key_points')
                        ->simple(TextInput::make('point')->required()->maxLength(500))
                        ->defaultItems(0)
                        ->helperText('3 to 5 facts.'),
                    Repeater::make('faq')
                        ->label('Questions and answers')
                        ->schema([
                            TextInput::make('question')->required()->maxLength(300),
                            Textarea::make('answer')->required()->rows(2)->maxLength(2000),
                        ])
                        ->defaultItems(0)
                        ->collapsible(),
                ]),

            Section::make('Sources and entities (GEO)')
                ->collapsible()
                ->schema([
                    Repeater::make('sources')
                        ->columns(3)
                        ->schema([
                            TextInput::make('name')->required()->maxLength(255)->placeholder('rbb24'),
                            TextInput::make('url')->label('URL')->required()->url()->maxLength(2000),
                            TextInput::make('title')->label('Title of the page')->maxLength(500),
                        ])
                        ->defaultItems(0)
                        ->minItems(fn (?NewsArticle $record) => $live($record) ? 1 : 0),
                    Repeater::make('entities')
                        ->helperText('The first one is what the news is about.')
                        ->columns(3)
                        ->schema([
                            TextInput::make('name')->required()->maxLength(255),
                            Select::make('type')->options(array_combine(NewsArticle::ENTITY_TYPES, NewsArticle::ENTITY_TYPES)),
                            TextInput::make('url')->label('Wikipedia or official URL')->url()->maxLength(2000),
                        ])
                        ->defaultItems(0),
                ]),

            Section::make('Image')
                ->columns(2)
                ->collapsible()
                ->schema([
                    FileUpload::make('image')
                        ->image()
                        ->disk('public')
                        ->directory('news')
                        ->maxSize(10240)
                        ->columnSpanFull()
                        ->helperText('1200 px wide or more.'),
                    TextInput::make('image_alt')->label('Alt text')->maxLength(255),
                    TextInput::make('image_credit')->label('Credit')->maxLength(255),
                    TextInput::make('image_caption')->label('Caption')->maxLength(500)->columnSpanFull(),
                ]),

            Section::make('SEO')
                ->columns(2)
                ->collapsible()
                ->schema([
                    TextInput::make('focus_keyword')->maxLength(255),
                    TextInput::make('meta_title')->maxLength(255)->helperText('30 to 60 characters, without "| Almanyadayız".'),
                    Textarea::make('meta_description')->rows(2)->maxLength(500)->columnSpanFull()->helperText('140 to 155 characters.'),
                    Toggle::make('noindex')->label('Hide from search engines'),
                ]),

            Section::make('Publishing')
                ->columns(2)
                ->schema([
                    Placeholder::make('state')
                        ->content(fn (?NewsArticle $record) => ucfirst($record?->state() ?? 'draft') . '. Use the buttons at the top of the edit page to publish.'),
                    DateTimePicker::make('published_at')
                        ->label('Publish date (Berlin time)')
                        ->timezone(config('news.timezone'))
                        ->seconds(false)
                        ->required($live)
                        ->visible(fn (?NewsArticle $record) => (bool) $record?->published_at),
                    TextInput::make('author_name')
                        ->label('Author')
                        ->maxLength(255)
                        ->helperText('A real person. Empty means Almanyadayız.'),
                    Toggle::make('is_featured')->label('Featured'),
                    Toggle::make('is_breaking')->label('Breaking'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image')->disk('public')->square()->size(48),
                TextColumn::make('title')->searchable()->sortable()->limit(60),
                TextColumn::make('category.name')->badge()->sortable(),
                TextColumn::make('state')
                    ->state(fn (NewsArticle $record) => $record->trashed() ? 'deleted' : $record->state())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'published' => 'success',
                        'scheduled' => 'info',
                        'archived'  => 'warning',
                        'deleted'   => 'danger',
                        default     => 'gray',
                    }),
                TextColumn::make('published_at')
                    ->label('Published')
                    ->dateTime('d M Y, H:i', config('news.timezone'))
                    ->sortable(),
                TextColumn::make('read_count')->label('Reads')->sortable(),
                TextColumn::make('created_at')->label('Created')->date('d M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(array_combine(NewsArticle::STATUSES, array_map('ucfirst', NewsArticle::STATUSES))),
                SelectFilter::make('category')->relationship('category', 'name'),
                TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        // The trash filter decides about deleted articles
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListNewsArticles::route('/'),
            'create' => Pages\CreateNewsArticle::route('/create'),
            'edit'   => Pages\EditNewsArticle::route('/{record}/edit'),
        ];
    }
}

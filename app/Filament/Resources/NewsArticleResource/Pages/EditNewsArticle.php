<?php

namespace App\Filament\Resources\NewsArticleResource\Pages;

use App\Filament\Resources\NewsArticleResource;
use App\Models\NewsArticle;
use App\Services\News\NewsAudit;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class EditNewsArticle extends EditRecord
{
    protected static string $resource = NewsArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('audit')
                ->label('SEO check')
                ->icon('heroicon-o-magnifying-glass')
                ->color('gray')
                ->modalHeading(fn () => 'Score: ' . $this->audit()['score'] . ' / 100')
                ->modalDescription(fn () => $this->auditList())
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
            Action::make('publish')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => ! $this->getRecord()->trashed() && $this->getRecord()->status !== NewsArticle::PUBLISHED)
                ->modalDescription('Saves the form and publishes the news.')
                ->form([
                    DateTimePicker::make('at')
                        ->label('Date (Berlin time)')
                        ->helperText('Leave empty to publish now. A later time schedules the news.')
                        ->timezone(config('news.timezone'))
                        ->seconds(false),
                ])
                ->action(function (array $data) {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    try {
                        $this->getRecord()->publish(filled($data['at'] ?? null) ? Carbon::parse($data['at']) : null);
                    } catch (ValidationException $e) {
                        $this->getRecord()->refresh();
                        $this->notifyIncomplete($e);

                        return;
                    }
                    Notification::make()->success()->title($this->getRecord()->isLive() ? 'The news is public.' : 'The news is scheduled.')->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('unpublish')
                ->icon('heroicon-o-eye-slash')
                ->color('warning')
                ->visible(fn () => $this->getRecord()->status === NewsArticle::PUBLISHED)
                ->requiresConfirmation()
                ->action(function () {
                    $this->getRecord()->update(['status' => NewsArticle::DRAFT]);
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('view')
                ->label('Open on the site')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->visible(fn () => $this->getRecord()->isLive())
                ->url(fn () => $this->getRecord()->publicUrl(), shouldOpenInNewTab: true),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (ValidationException $e) {
            $this->notifyIncomplete($e);
            $this->halt();
        }
    }

    private function notifyIncomplete(ValidationException $e): void
    {
        Notification::make()
            ->danger()
            ->title('The news is not complete')
            ->body(implode(' ', $e->errors()['status'] ?? [$e->getMessage()]))
            ->persistent()
            ->send();
    }

    private function audit(): array
    {
        return app(NewsAudit::class)->run($this->getRecord());
    }

    private function auditList(): Htmlable
    {
        $audit = $this->audit();
        $lines = [
            ...array_map(fn (string $m) => '<li><strong>Must be fixed:</strong> ' . e($m) . '</li>', $audit['errors']),
            ...array_map(fn (string $m) => '<li>' . e($m) . '</li>', $audit['warnings']),
        ];

        return new HtmlString('Checks the saved version.<ul class="mt-4 list-disc space-y-2 ps-4 text-start">' . (implode('', $lines) ?: '<li>Nothing to improve.</li>') . '</ul>');
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk\Pages;

use App\Filament\Resources\Helpdesk\KbArticleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Helpdesk\Domain\Models\KbArticle;

final class ManageKbArticles extends ManageRecords
{
    protected static string $resource = KbArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(static fn (array $data, ?KbArticle $record = null): array => KbArticleResource::clean($data, $record))];
    }
}

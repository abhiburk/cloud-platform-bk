<?php

declare(strict_types=1);

namespace App\Filament\Resources\Notifications\Pages;

use App\Filament\Resources\Notifications\AnnouncementResource;
use Filament\Resources\Pages\CreateRecord;
use Modules\Shared\Domain\Scalar;

/** Saves a draft; sending is a separate, confirmed action on the list. */
final class CreateAnnouncement extends CreateRecord
{
    protected static string $resource = AnnouncementResource::class;

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['status' => 'draft', 'created_by' => auth('staff')->user()?->email, 'customer_ids' => $data['customer_ids'] ?? []];
    }

    protected function getRedirectUrl(): string
    {
        return Scalar::string(AnnouncementResource::getUrl('index'));
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What kind of system a Source connects to. Each kind has its own
 * ingester that knows how to crawl, fetch, and split documents for
 * that platform.
 */
enum SourceKind: string
{
    case GoogleDrive = 'google_drive';
    case Notion      = 'notion';
    case Confluence  = 'confluence';
    case SharePoint  = 'sharepoint';
    case Sheets      = 'sheets';
    case Manual      = 'manual';        // direct upload via dashboard

    public function label(): string
    {
        return match ($this) {
            self::GoogleDrive => 'Google Drive',
            self::Notion      => 'Notion',
            self::Confluence  => 'Confluence',
            self::SharePoint  => 'SharePoint',
            self::Sheets      => 'Google Sheets',
            self::Manual      => 'Manual upload',
        };
    }
}

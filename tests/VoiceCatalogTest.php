<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

final class VoiceCatalogTest extends TestCase
{
    public function testCatalogContainsDownloadMetadata(): void
    {
        $json = file_get_contents(dirname(__DIR__).'/public/v1/voices.json');
        self::assertIsString($json);
        $catalog = json_decode($json, flags: JSON_THROW_ON_ERROR);

        self::assertIsObject($catalog);
        self::assertEqualsCanonicalizing(['version', 'voices'], array_keys(get_object_vars($catalog)));
        self::assertIsInt($catalog->version ?? null);
        self::assertGreaterThan(0, $catalog->version);
        self::assertIsArray($catalog->voices ?? null);
        self::assertNotEmpty($catalog->voices);

        $voiceIds = [];
        foreach ($catalog->voices as $voice) {
            self::assertIsObject($voice);
            self::assertEqualsCanonicalizing(
                ['id', 'engine', 'languages', 'gender', 'displayName', 'sampleUrl', 'files'],
                array_keys(get_object_vars($voice)),
            );
            foreach (['id', 'engine', 'displayName'] as $field) {
                self::assertIsString($voice->{$field} ?? null, "Missing voice field: $field");
                self::assertNotSame('', $voice->{$field}, "Empty voice field: $field");
            }
            self::assertNotContains($voice->id, $voiceIds, 'Duplicate voice ID');
            $voiceIds[] = $voice->id;

            self::assertContains($voice->gender, ['male', 'female']);
            self::assertIsArray($voice->languages ?? null);
            self::assertNotEmpty($voice->languages);
            foreach ($voice->languages as $language) {
                self::assertIsString($language);
                self::assertNotSame('', $language);
            }
            self::assertHttpsUrl($voice->sampleUrl ?? null);
            self::assertDownloadFiles($voice->files ?? null, $voice->id);
        }
    }

    private static function assertDownloadFiles(mixed $files, string $owner): void
    {
        self::assertIsArray($files);
        self::assertNotEmpty($files);
        $fileNames = [];
        foreach ($files as $file) {
            self::assertIsObject($file);
            self::assertIsString($file->name ?? null);
            self::assertNotSame('', $file->name);
            self::assertNotContains($file->name, $fileNames, "Duplicate file for $owner");
            $fileNames[] = $file->name;

            self::assertHttpsUrl($file->url ?? null);
            self::assertIsString($file->sha256 ?? null);
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/iD', $file->sha256, $file->name);
            self::assertIsInt($file->size ?? null, $file->name);
            self::assertGreaterThan(0, $file->size, $file->name);
        }
    }

    private static function assertHttpsUrl(mixed $url): void
    {
        self::assertIsString($url);
        self::assertNotFalse(filter_var($url, FILTER_VALIDATE_URL));
        self::assertSame('https', parse_url($url, PHP_URL_SCHEME));
    }
}

<?php

namespace Database\Seeders\Concerns;

use App\Actions\Audit\RecordAudit;
use App\Actions\Cms\ManageNewsPost;
use App\Actions\Cms\ManageRegulation;
use App\Actions\Imports\ImportLegacyContent;
use App\Enums\AuditAction;
use App\Models\NewsPost;
use App\Models\RegulationContentState;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

trait SeedsClubPublications
{
    /** @param array<string, mixed> $entry */
    private function seedClubNews(User $actor, array $entry, ImportLegacyContent $import, string $directory): void
    {
        $slug = 'archiwum-activefit-'.substr(hash('sha256', $entry['source']), 0, 24);
        if (NewsPost::where('slug', $slug)->exists()) {
            return;
        }
        $post = $import->import($actor, $entry, $directory);
        if (! $post instanceof NewsPost || ! ($entry['data']['is_published'] ?? false)) {
            return;
        }
        // Only reviewed seed data restores previously approved publication dates.
        app(ManageNewsPost::class)->save($actor, $post->id, [
            'title' => $post->title, 'excerpt' => $post->excerpt, 'body' => $post->body,
            'is_published' => true, 'published_at' => $entry['data']['published_at'],
            'revision' => $post->revision, 'current_media_id' => $post->cover_media_id,
            'remove_image' => false, 'alt_text' => $entry['alt'] ?? null,
        ], null);
    }

    /** @param array<string, mixed> $entry */
    private function seedClubRegulation(User $actor, array $entry, ImportLegacyContent $import, string $directory): void
    {
        $version = app(ManageRegulation::class)->save($actor, null, [
            'body' => $entry['data']['body'],
            'revision' => RegulationContentState::findOrFail(1)->revision,
            'current_media_id' => null, 'remove_image' => false,
            'alt_text' => $entry['alt'] ?? null,
        ], $import->image($entry['image'] ?? null, $directory));
        if (($entry['data']['published_at'] ?? null) === null) {
            return;
        }
        DB::transaction(function () use ($version, $entry, $actor): void {
            $state = RegulationContentState::lock();
            // Publish only the new draft, preserving the reviewed UTC snapshot date.
            $version->forceFill(['published_at' => CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $entry['data']['published_at'], 'UTC')])->save();
            app(RecordAudit::class)->handle(AuditAction::RegulationPublished, $version->id, $actor, null, null, ['changed_fields' => ['published_at']]);
            $state->advance();
        });
    }
}

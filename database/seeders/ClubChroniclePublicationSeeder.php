<?php

namespace Database\Seeders;

use App\Actions\Cms\ManageNewsPost;
use App\Models\NewsPost;
use Database\Seeders\Concerns\SeedsClubData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClubChroniclePublicationSeeder extends Seeder
{
    use SeedsClubData;

    public function run(): void
    {
        $actor = $this->clubContentActor();
        $this->call(ClubNewsSeeder::class);
        $manage = app(ManageNewsPost::class);
        /** @var list<string> $slugs */
        $slugs = config('club-chronicle.legacy_slugs', []);
        if (count($slugs) !== 53 || count(array_unique($slugs)) !== 53) {
            throw new RuntimeException('Expected the complete 53-entry club chronicle order. Refresh the configuration cache.');
        }

        DB::transaction(function () use ($actor, $manage, $slugs): void {
            $posts = NewsPost::query()->whereIn('slug', $slugs)->orderBy('id')->lockForUpdate()->get();
            if ($posts->count() !== 53) {
                throw new RuntimeException('The club chronicle import is incomplete. No publication changes were applied.');
            }
            foreach ($posts as $post) {
                if ($post->published_at?->isFuture()) {
                    throw new RuntimeException('A chronicle entry has a future publication date. Review it before publishing the archive.');
                }
                if (! $post->is_published || $post->published_at === null) {
                    $manage->visibility($actor, $post->id, $post->revision, true);
                }
            }

            // Hide only the explicitly reviewed demo post, never unrelated editorial posts.
            $demo = NewsPost::query()->where('slug', 'test-01m7q0dwyfgrbw1fyeez6wn0e5')->where('title', 'test')->lockForUpdate()->first();
            if ($demo?->is_published) {
                $manage->visibility($actor, $demo->id, $demo->revision, false);
            }
        });
    }
}

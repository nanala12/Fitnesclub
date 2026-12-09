<?php

namespace Database\Seeders\Concerns;

use App\Actions\Imports\ImportLegacyContent;
use App\Enums\UserRole;
use App\Models\ClubSetting;
use App\Models\GalleryImage;
use App\Models\OpeningHour;
use App\Models\RegulationVersion;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

trait SeedsClubData
{
    use SeedsClubPublications;

    private function seedClubBundle(string $bundle): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Club content seeders are restricted to local/testing environments.');
        }

        $admins = User::query()->where('role', UserRole::Admin)->whereNull('suspended_at')->whereNotNull('email_verified_at');
        $email = config('bootstrap.admin.email');
        $actor = (clone $admins)->where('bootstrap_key', 'initial-admin')->first();
        if ($actor === null && is_string($email) && trim($email) !== '') {
            $actor = (clone $admins)->where('email', mb_strtolower(trim($email)))->first();
        }
        if ($actor === null) {
            $candidates = $admins->limit(2)->get();
            $actor = $candidates->count() === 1 ? $candidates->first() : null;
        }
        if ($actor === null) {
            throw new RuntimeException('Create a verified administrator with AdminUserSeeder first, or select an existing administrator using BOOTSTRAP_ADMIN_EMAIL.');
        }

        $import = app(ImportLegacyContent::class);
        $file = database_path('seeders/data/activefit/'.$bundle.'.json');
        $entries = $import->read($file);
        // Serialize local seed processes for this database without holding an upload transaction.
        $connection = config('database.default');
        $database = config('database.connections.'.$connection.'.database');
        $lockPath = storage_path('framework/cache/club-content-seed-'.hash('sha256', $connection.':'.$database).'.lock');
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open the club content seed lock.');
        }
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another club content seeder is running.');
            }
            $regulationsExist = RegulationVersion::query()->exists();
            $galleryCounts = [];
            $seenGallery = [];
            if ($bundle === 'gallery') {
                foreach (GalleryImage::with(['media', 'category'])->get() as $image) {
                    $asset = $image->media;
                    if ($asset !== null && $image->category !== null && Storage::disk($asset->disk)->exists($asset->path)) {
                        $hash = hash_file('sha256', Storage::disk($asset->disk)->path($asset->path));
                        $key = $image->category->name.':'.$hash;
                        $galleryCounts[$key] = ($galleryCounts[$key] ?? 0) + 1;
                    }
                }
            }
            foreach ($entries as $entry) {
                // Initial content only: never replace an operator's contact details or regulation.
                if ($entry['kind'] === 'contact' && $this->hasClubContact()) {
                    continue;
                }
                if ($entry['kind'] === 'regulation' && $regulationsExist) {
                    continue;
                }
                if ($entry['kind'] === 'news') {
                    $this->seedClubNews($actor, $entry, $import, dirname($file));

                    continue;
                }
                if ($entry['kind'] === 'regulation') {
                    $this->seedClubRegulation($actor, $entry, $import, dirname($file));

                    continue;
                }
                if ($entry['kind'] === 'gallery_image') {
                    $image = $import->image($entry['image'], dirname($file));
                    $key = $entry['data']['category'].':'.hash_file('sha256', $image->getPathname());
                    $seenGallery[$key] = ($seenGallery[$key] ?? 0) + 1;
                    // Preserve source repetitions while avoiding duplicates on a rerun.
                    if (($galleryCounts[$key] ?? 0) >= $seenGallery[$key]) {
                        continue;
                    }
                }
                $import->import($actor, $entry, dirname($file));
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function hasClubContact(): bool
    {
        $club = ClubSetting::query()->find(1);
        foreach (['club_name', 'contact_email', 'contact_phone', 'street_address', 'postal_code', 'city', 'map_url'] as $field) {
            if (filled($club?->getAttribute($field))) {
                return true;
            }
        }

        return OpeningHour::query()->exists();
    }
}

<?php

namespace App\Actions\Imports;

use App\Actions\Cms\ManageClubContent;
use App\Actions\Cms\ManageGallery;
use App\Actions\Cms\ManageHomepageContent;
use App\Actions\Cms\ManageNewsPost;
use App\Actions\Cms\ManagePriceList;
use App\Actions\Cms\ManageRegulation;
use App\Actions\Memberships\ManageMembershipPlan;
use App\Enums\HomepageSection;
use App\Models\ClubContentState;
use App\Models\ClubSetting;
use App\Models\GalleryCategory;
use App\Models\GalleryContentState;
use App\Models\HomepageContentList;
use App\Models\MembershipPlan;
use App\Models\NewsPost;
use App\Models\OfferTile;
use App\Models\PriceListCategory;
use App\Models\PriceListService;
use App\Models\RegulationContentState;
use App\Models\RegulationVersion;
use App\Models\User;
use App\Rules\CmsImage;
use App\Support\Cms\RichTextSanitizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

/** Imports a reviewed local bundle, never fetches arbitrary remote URLs. */
class ImportLegacyContent
{
    /** @param array<string, mixed> $entry */
    public function import(User $actor, array $entry, string $directory): Model
    {
        Gate::forUser($actor)->authorize('manage', OfferTile::class);
        $kind = $entry['kind'];
        $data = $entry['data'];
        $image = $this->image($entry['image'] ?? null, $directory);
        $alt = Str::limit($entry['alt'] ?? $data['title'] ?? $data['name'] ?? '', 255, '');
        $imageFields = ['current_media_id' => null, 'remove_image' => false, 'alt_text' => $alt];
        if (in_array($kind, ['offer', 'slide'], true)) {
            $section = $kind === 'offer' ? HomepageSection::Tiles : HomepageSection::Slides;
            $model = $section->model();
            $existing = $model::where('title', $data['title'])->first();
            if ($existing) {
                return $existing;
            }

            $item = app(ManageHomepageContent::class)->save($actor, $section, null, [
                ...$data, ...$imageFields, 'revision' => HomepageContentList::findOrFail($section->value)->revision,
                'link_url' => '/cennik', 'is_published' => true,
            ], $image);
            if (isset($entry['position'])) {
                $ids = $model::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
                $position = array_search($item->id, $ids, true);
                while ($position !== false && $position > $entry['position']) {
                    app(ManageHomepageContent::class)->move($actor, $section, $item->id, HomepageContentList::findOrFail($section->value)->revision, 'up');
                    $position--;
                }
            }

            return $item;
        }
        if ($kind === 'news') {
            // Stable source-derived slug also recovers a crash before the receipt was written.
            $slug = 'archiwum-activefit-'.substr(hash('sha256', $entry['source']), 0, 24);
            if ($existing = NewsPost::where('slug', $slug)->first()) {
                return $existing;
            }
            $body = $data['body'];
            $excerpt = $data['excerpt'];
            $post = app(ManageNewsPost::class)->save($actor, null, [
                ...$data, ...$imageFields, 'body' => $body, 'excerpt' => Str::limit($excerpt, 1000, ''),
                'revision' => 0, 'is_published' => false, 'published_at' => null,
            ], $image);
            $post->forceFill(['slug' => $slug])->save();

            return $post;
        }
        if ($kind === 'gallery_category') {
            return GalleryCategory::where('name', $data['name'])->first() ?? app(ManageGallery::class)->saveCategory($actor, null, [
                ...$data, 'revision' => GalleryContentState::findOrFail(1)->revision,
            ]);
        }
        if ($kind === 'gallery_image') {
            $category = GalleryCategory::where('name', $data['category'])->firstOrFail();

            return app(ManageGallery::class)->saveImage($actor, null, [
                'gallery_category_id' => $category->id, 'is_published' => true,
                'revision' => GalleryContentState::findOrFail(1)->revision,
                'current_media_id' => null, 'alt_text' => $alt,
            ], $image);
        }
        if ($kind === 'category') {
            return PriceListCategory::where('name', $data['name'])->first() ?? app(ManagePriceList::class)->save($actor, 'category', null, [
                ...$data, 'is_published' => true, 'revision' => 0,
            ]);
        }
        if (in_array($kind, ['service', 'plan'], true)) {
            $category = PriceListCategory::where('name', $data['category_name'])->firstOrFail();
            unset($data['category_name']);
            $data['category'] = $category->key;
            if ($kind === 'service') {
                return PriceListService::where('category', $category->key)->where('name', $data['name'])->first() ?? app(ManagePriceList::class)->save($actor, 'service', null, [...$data, 'revision' => 0, 'is_published' => true]);
            }

            return MembershipPlan::where('category', $category->key)->where('name', $data['name'])->first() ?? app(ManageMembershipPlan::class)->save($actor, null, [
                ...$data, 'revision' => 0, 'is_active' => true, 'is_public' => true, 'is_featured' => false,
            ]);
        }
        if ($kind === 'contact') {
            app(ManageClubContent::class)->saveContact($actor, ClubContentState::findOrFail(1)->revision, $data['settings'], $data['hours']);

            return ClubSetting::findOrFail(1);
        }
        if ($kind === 'regulation') {
            // Never make historical epidemic rules the current checkout regulation.
            $body = app(RichTextSanitizer::class)->clean($data['body']);
            if ($existing = RegulationVersion::where('body', $body)->first()) {
                return $existing;
            }

            return app(ManageRegulation::class)->save($actor, null, [
                'body' => $body, ...$imageFields, 'revision' => RegulationContentState::findOrFail(1)->revision,
            ], $image);
        }

        throw new RuntimeException('Unsupported import record.');
    }

    public function image(?string $relative, string $directory): ?UploadedFile
    {
        if ($relative === null) {
            return null;
        }
        $root = realpath($directory);
        $file = realpath($directory.'/'.$relative);
        if ($root === false || $file === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            throw new RuntimeException('Image must be a file inside the import bundle.');
        }

        return new UploadedFile($file, basename($file), null, null, true);
    }

    /** @return list<array<string, mixed>> */
    public function read(string $file): array
    {
        $bundle = json_decode(File::get($file), true, 512, JSON_THROW_ON_ERROR);
        Validator::make($bundle, [
            'source' => ['required', 'in:https://www.activefit.pl/'],
            'entries' => ['required', 'array', 'max:5000'], 'entries.*' => ['required', 'array'],
            'entries.*.kind' => ['required', 'in:offer,slide,news,gallery_category,gallery_image,category,service,plan,contact,regulation'],
            'entries.*.source' => ['required', 'string'], 'entries.*.data' => ['required', 'array'],
            'entries.*.image' => ['nullable', 'string'], 'entries.*.alt' => ['nullable', 'string'],
            'entries.*.position' => ['sometimes', 'integer', 'min:0'],
        ])->validate();
        $validatedImages = [];
        foreach ($bundle['entries'] as $entry) {
            $relative = $entry['image'] ?? null;
            if ($relative !== null && ! isset($validatedImages[$relative])) {
                Validator::make(['image' => $this->image($relative, dirname($file))], ['image' => ['required', new CmsImage]])->validate();
                $validatedImages[$relative] = true;
            }
        }

        return $bundle['entries'];
    }
}

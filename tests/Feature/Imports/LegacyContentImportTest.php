<?php

use App\Actions\Imports\ImportLegacyContent;
use App\Models\GalleryImage;
use App\Models\MembershipPlan;
use App\Models\NewsPost;
use App\Models\OfferTile;
use App\Models\RegulationVersion;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(DatabaseMigrations::class);

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    $this->directory = sys_get_temp_dir().'/activefit-import-test-'.bin2hex(random_bytes(8));
    File::makeDirectory($this->directory.'/media', 0700, true);
    File::put($this->directory.'/media/photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1n8AAAAASUVORK5CYII='));
    $this->admin = User::factory()->admin()->create();
});
afterEach(function () {
    File::deleteDirectory($this->directory);
});
function legacyBundle(string $directory, array $entries): string
{
    $path = $directory.'/bundle.json';
    File::put($path, json_encode(['source' => 'https://www.activefit.pl/', 'entries' => $entries], JSON_THROW_ON_ERROR));

    return $path;
}
function legacyRecord(string $kind, array $data, ?string $image = null): array
{
    return ['kind' => $kind, 'source' => 'https://www.activefit.pl/'.$kind, 'data' => $data, 'image' => $image, 'alt' => 'Zdjęcie klubu'];
}

test('preview does not write records or receipts', function () {
    $path = legacyBundle($this->directory, [legacyRecord('offer', ['title' => 'Oferta źródłowa', 'description' => 'Opis'], 'media/photo.png')]);
    $this->artisan('cms:import-legacy', ['bundle' => $path])->assertSuccessful();
    expect(OfferTile::count())->toBe(0)->and(File::exists($path.'.receipt.json'))->toBeFalse();
});

test('replaying import preserves edits and does not duplicate owned images', function () {
    $path = legacyBundle($this->directory, [
        legacyRecord('offer', ['title' => 'Oferta źródłowa', 'description' => 'Opis'], 'media/photo.png'),
        legacyRecord('gallery_category', ['name' => 'Zdjęcia klubu', 'short_description' => null, 'is_published' => true]),
        legacyRecord('gallery_image', ['category' => 'Zdjęcia klubu'], 'media/photo.png'),
    ]);
    $options = ['bundle' => $path, '--apply' => true, '--admin' => $this->admin->id];
    $this->artisan('cms:import-legacy', $options)->assertSuccessful();
    OfferTile::sole()->forceFill(['short_description' => 'Ręczna korekta'])->save();
    $this->artisan('cms:import-legacy', $options)->assertSuccessful();
    expect(OfferTile::count())->toBe(1)->and(OfferTile::sole()->short_description)->toBe('Ręczna korekta')
        ->and(GalleryImage::count())->toBe(1)->and(count(Storage::disk('local')->allFiles('cms')))->toBe(2);
});

test('undated news and historical regulation are sanitized drafts and existing publication remains current', function () {
    $current = RegulationVersion::forceCreate(['version_number' => 1, 'body' => '<p>Aktualny regulamin</p>', 'published_at' => now(), 'created_by_user_id' => $this->admin->id]);
    $path = legacyBundle($this->directory, [
        legacyRecord('news', ['title' => 'Archiwalna wiadomość', 'excerpt' => 'Opis', 'body' => '<p>Treść archiwalna</p><script>alert(1)</script>']),
        legacyRecord('regulation', ['body' => '<p>Regulamin z okresu epidemii</p><iframe src="https://example.test"></iframe>']),
    ]);
    $this->artisan('cms:import-legacy', ['bundle' => $path, '--apply' => true, '--admin' => $this->admin->id])->assertSuccessful();
    $post = NewsPost::sole();
    expect($post->is_published)->toBeFalse()->and($post->published_at)->toBeNull()->and($post->body)->toBe('<p>Treść archiwalna</p>');
    expect(RegulationVersion::whereNotNull('published_at')->sole()->id)->toBe($current->id)
        ->and(RegulationVersion::whereNull('published_at')->sole()->body)->toBe('<p>Regulamin z okresu epidemii</p>');
});

test('source entry package uses current timed terms and integer grosz without changing existing plan', function () {
    $existing = MembershipPlan::factory()->create(['price_grosz' => 9876]);
    $path = legacyBundle($this->directory, [
        legacyRecord('category', ['name' => 'Katalog źródłowy', 'sort_order' => 10]),
        legacyRecord('plan', ['name' => '8 treningów', 'category_name' => 'Katalog źródłowy', 'price' => '165', 'sort_order' => 0,
            'description' => 'Bez ograniczenia czasowego', 'kind' => 'entries', 'included_entries' => 8, 'duration_months' => null]),
    ]);
    $this->artisan('cms:import-legacy', ['bundle' => $path, '--apply' => true, '--admin' => $this->admin->id])->assertSuccessful();
    $plan = MembershipPlan::where('name', '8 treningów')->sole();
    expect($plan->price_grosz)->toBe(16500)->and($plan->duration_months)->toBe(2)->and($plan->included_entries)->toBe(8)
        ->and($plan->is_public)->toBeTrue()->and($plan->is_active)->toBeTrue()->and($existing->fresh()->price_grosz)->toBe(9876);
});

test('source file escaping bundle directory is rejected before writes', function () {
    $path = legacyBundle($this->directory, [legacyRecord('offer', ['title' => 'Oferta', 'description' => 'Opis'], '../outside.png')]);
    expect(fn () => app(ImportLegacyContent::class)->read($path))->toThrow(RuntimeException::class);
    expect(OfferTile::count())->toBe(0);
});

test('imported offering can lead the homepage without deleting earlier content', function () {
    $existing = OfferTile::forceCreate(['title' => 'Wcześniejsza oferta', 'short_description' => 'Zachowaj mnie', 'sort_order' => 0, 'is_published' => true]);
    $entry = [...legacyRecord('offer', ['title' => 'Trening siłowy', 'description' => 'Opis źródłowy'], 'media/photo.png'), 'position' => 0];
    $path = legacyBundle($this->directory, [$entry]);
    $this->artisan('cms:import-legacy', ['bundle' => $path, '--apply' => true, '--admin' => $this->admin->id])->assertSuccessful();
    expect(OfferTile::orderBy('sort_order')->first()->title)->toBe('Trening siłowy')
        ->and($existing->fresh()->short_description)->toBe('Zachowaj mnie');
});

test('invalid image prevents entire bundle from starting', function () {
    File::put($this->directory.'/media/fake.png', '<script>alert(1)</script>');
    $path = legacyBundle($this->directory, [legacyRecord('offer', ['title' => 'Oferta', 'description' => 'Opis'], 'media/fake.png')]);
    expect(fn () => app(ImportLegacyContent::class)->read($path))->toThrow(ValidationException::class);
    expect(OfferTile::count())->toBe(0);
});

test('customers cannot import club content', function () {
    $customer = User::factory()->create();
    expect(fn () => app(ImportLegacyContent::class)->import($customer, legacyRecord('offer', ['title' => 'Oferta', 'description' => 'Opis']), $this->directory))
        ->toThrow(AuthorizationException::class);
});

test('command refuses production before reading a bundle', function () {
    app()->instance('env', 'production');
    $this->artisan('cms:import-legacy', ['bundle' => '/missing.json', '--apply' => true, '--admin' => $this->admin->id])->assertFailed();
    app()->instance('env', 'testing');
});

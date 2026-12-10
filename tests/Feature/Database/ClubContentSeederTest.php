<?php

use App\Models\AuditLog;
use App\Models\ClubSetting;
use App\Models\DocumentDelivery;
use App\Models\GalleryCategory;
use App\Models\GalleryImage;
use App\Models\HeroSlide;
use App\Models\MediaAsset;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\NewsPost;
use App\Models\OfferTile;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PriceListCategory;
use App\Models\PriceListService;
use App\Models\RegulationVersion;
use App\Models\User;
use Database\Seeders\ClubContentSeeder;
use Database\Seeders\ClubPriceListSeeder;
use Database\Seeders\ClubWebsiteSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseMigrations::class);

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    Notification::fake();
    Queue::fake();
    Http::preventStrayRequests();
    config(['bootstrap.admin.email' => null]);
    $this->admin = User::factory()->admin()->create();
});

test('website seed restores reviewed publications media and contact without external side effects', function () {
    $this->seed(ClubWebsiteSeeder::class);

    expect(OfferTile::count())->toBe(10)
        ->and(HeroSlide::count())->toBe(5)
        ->and(NewsPost::count())->toBe(53)
        ->and(NewsPost::where('is_published', true)->count())->toBe(9)
        ->and(NewsPost::whereNotNull('published_at')->count())->toBe(9)
        ->and(RegulationVersion::count())->toBe(6)
        ->and(RegulationVersion::whereNotNull('published_at')->count())->toBe(5)
        ->and(ClubSetting::findOrFail(1)->contact_phone)->toBe('+48693388508')
        ->and(ClubSetting::findOrFail(1)->city)->toBe('Pleszew')
        ->and(OpeningHour::count())->toBe(7)
        ->and(OpeningHour::where('weekday', 7)->sole()->opens_at)->toBeNull()
        ->and(MembershipPlan::count())->toBe(0);

    foreach (MediaAsset::all() as $asset) {
        Storage::disk($asset->disk)->assertExists($asset->path);
        expect($asset->owner_id)->not->toBeNull();
    }
    expect(MediaAsset::count())->toBe(70)
        ->and(AuditLog::where('actor_user_id', $this->admin->id)->count())->toBeGreaterThan(0)
        ->and(Order::count())->toBe(0)
        ->and(Payment::count())->toBe(0)
        ->and(Membership::count())->toBe(0)
        ->and(DocumentDelivery::count())->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('price list seed links every price to its category and uses current entry validity and integer grosz', function () {
    $before = PriceListCategory::count();
    $this->seed(ClubPriceListSeeder::class);

    expect(PriceListCategory::count())->toBe($before + 6)
        ->and(MembershipPlan::count())->toBe(9)
        ->and(PriceListService::count())->toBe(18)
        ->and(OfferTile::count())->toBe(0);
    foreach (MembershipPlan::with('priceCategory')->get() as $plan) {
        expect($plan->priceCategory)->not->toBeNull()
            ->and($plan->price_grosz)->toBeInt()
            ->and($plan->is_active)->toBeTrue()
            ->and($plan->is_public)->toBeTrue();
    }
    foreach (PriceListService::with('priceCategory')->get() as $service) {
        expect($service->priceCategory)->not->toBeNull()->and($service->price_grosz)->toBeInt();
    }
    expect(MembershipPlan::where('name', '4 treningi')->sole()->duration_months)->toBe(1)
        ->and(MembershipPlan::where('name', '4 treningi')->sole()->price_grosz)->toBe(12000)
        ->and(MembershipPlan::where('name', '8 treningów')->sole()->duration_months)->toBe(2)
        ->and(MembershipPlan::where('name', '8 treningów')->sole()->price_grosz)->toBe(16500)
        ->and(MembershipPlan::where('name', 'Wejście normalne')->sole()->duration_months)->toBeNull();
});

test('repeating the combined seed preserves manual edits and never duplicates media prices or audit', function () {
    $this->seed(ClubContentSeeder::class);
    $models = [OfferTile::class, HeroSlide::class, NewsPost::class, RegulationVersion::class, MediaAsset::class, PriceListCategory::class, MembershipPlan::class, PriceListService::class, AuditLog::class, GalleryCategory::class, GalleryImage::class];
    $counts = array_map(fn ($model) => $model::count(), $models);
    $files = Storage::disk('local')->allFiles('cms');
    expect(GalleryCategory::count())->toBe(3)->and(GalleryImage::count())->toBe(40);
    $this->get(route('public.regulations'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/Regulations')->where('regulation.versionNumber', 5));
    $this->get(route('public.news.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/News/Index')->where('posts.total', 9));
    $this->get(route('public.gallery'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/Gallery')->has('images.data', 24)->where('images.total', fn ($total) => $total > 0));

    $galleryImage = GalleryImage::firstOrFail();
    $galleryImage->forceFill(['is_published' => false])->save();
    OfferTile::firstOrFail()->forceFill(['short_description' => 'Ręcznie poprawiony opis'])->save();
    $plan = MembershipPlan::where('name', '4 treningi')->sole();
    $plan->forceFill(['price_grosz' => 13500, 'is_public' => false])->save();
    $post = NewsPost::firstOrFail();
    $post->forceFill(['body' => '<p>Poprawiona aktualność</p>', 'is_published' => false])->save();
    ClubSetting::findOrFail(1)->forceFill(['city' => 'Poprawiony adres'])->save();
    $order = Order::factory()->create(['membership_plan_id' => $plan->id]);
    $snapshot = $order->plan_snapshot;

    $this->seed(ClubContentSeeder::class);

    expect(array_map(fn ($model) => $model::count(), $models))->toBe($counts)
        ->and(Storage::disk('local')->allFiles('cms'))->toBe($files)
        ->and(OfferTile::firstOrFail()->short_description)->toBe('Ręcznie poprawiony opis')
        ->and($plan->fresh()->price_grosz)->toBe(13500)
        ->and($plan->fresh()->is_public)->toBeFalse()
        ->and($post->fresh()->body)->toBe('<p>Poprawiona aktualność</p>')
        ->and($post->fresh()->is_published)->toBeFalse()
        ->and(ClubSetting::findOrFail(1)->city)->toBe('Poprawiony adres')
        ->and($order->fresh()->plan_snapshot)->toEqual($snapshot)
        ->and($galleryImage->fresh()->is_published)->toBeFalse();
});

test('existing contact hours and published regulation are preserved on the first seed', function () {
    ClubSetting::forceCreate(['id' => 1, 'contact_email' => 'club@example.test']);
    OpeningHour::forceCreate(['weekday' => 1, 'opens_at' => '10:00', 'closes_at' => '18:00', 'is_closed' => false]);
    $regulation = RegulationVersion::forceCreate(['version_number' => 1, 'body' => '<p>Aktualny regulamin</p>', 'published_at' => now(), 'created_by_user_id' => $this->admin->id]);

    $this->seed(ClubWebsiteSeeder::class);

    expect(ClubSetting::findOrFail(1)->contact_email)->toBe('club@example.test')
        ->and(OpeningHour::count())->toBe(1)
        ->and(OpeningHour::sole()->opens_at)->toStartWith('10:00')
        ->and(RegulationVersion::sole()->id)->toBe($regulation->id)
        ->and($regulation->fresh()->published_at)->not->toBeNull();
});

test('default production seeding installs the full content and is repeatable without changing accounts or orders', function () {
    $customer = User::factory()->create();
    $users = User::orderBy('id')->get()->map(fn ($user) => $user->getRawOriginal())->all();
    $order = Order::factory()->create(['purchaser_user_id' => $customer->id]);
    $beforeOrder = $order->refresh()->getRawOriginal();
    app()->instance('env', 'production');
    try {
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        $auditCount = AuditLog::count();
        $files = Storage::disk('local')->allFiles('cms');
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        expect(OfferTile::count())->toBe(10)
            ->and(HeroSlide::count())->toBe(5)
            ->and(NewsPost::count())->toBe(53)
            ->and(RegulationVersion::count())->toBe(6)
            ->and(GalleryImage::count())->toBe(40)
            ->and(PriceListService::count())->toBe(18)
            ->and(MembershipPlan::count())->toBe(10)
            ->and(AuditLog::count())->toBe($auditCount)
            ->and(Storage::disk('local')->allFiles('cms'))->toBe($files)
            ->and(User::orderBy('id')->get()->map(fn ($user) => $user->getRawOriginal())->all())->toEqual($users)
            ->and($order->fresh()->getRawOriginal())->toEqual($beforeOrder);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    } finally {
        app()->instance('env', 'testing');
    }
});

test('explicit content seeder also works in production', function () {
    app()->instance('env', 'production');
    try {
        $this->artisan('db:seed', ['--class' => ClubContentSeeder::class, '--force' => true])->assertSuccessful();
        expect(OfferTile::count())->toBe(10)->and(GalleryImage::count())->toBe(40)->and(MembershipPlan::count())->toBe(9);
    } finally {
        app()->instance('env', 'testing');
    }
});

test('default seeding without an eligible administrator fails before any content is written', function () {
    $this->admin->delete();
    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(RuntimeException::class, 'Create a verified administrator');
    expect(OfferTile::count())->toBe(0)->and(MediaAsset::count())->toBe(0)->and(MembershipPlan::count())->toBe(0)->and(User::count())->toBe(0);
});

test('club seeds refuse missing suspended or unverified administrators', function (string $state) {
    match ($state) {
        'missing' => $this->admin->delete(),
        'suspended' => $this->admin->forceFill(['suspended_at' => now()])->save(),
        'unverified' => $this->admin->forceFill(['email_verified_at' => null])->save(),
    };
    expect(fn () => $this->seed(ClubPriceListSeeder::class))->toThrow(RuntimeException::class, 'Create a verified administrator');
    expect(MembershipPlan::count())->toBe(0)->and(PriceListService::count())->toBe(0);
})->with(['missing', 'suspended', 'unverified']);

test('multiple administrators require a selected identity and record that administrator in audit', function () {
    $other = User::factory()->admin()->create();
    expect(fn () => $this->seed(ClubPriceListSeeder::class))->toThrow(RuntimeException::class, 'Create a verified administrator');
    config(['bootstrap.admin.email' => mb_strtoupper($other->email)]);
    $this->seed(ClubPriceListSeeder::class);
    expect(AuditLog::where('actor_user_id', $other->id)->count())->toBe(33)
        ->and(AuditLog::where('actor_user_id', $this->admin->id)->count())->toBe(0);
});

test('club seed refuses a concurrent run before writing catalog records', function () {
    $connection = config('database.default');
    $database = config('database.connections.'.$connection.'.database');
    $path = storage_path('framework/cache/club-content-seed-'.hash('sha256', $connection.':'.$database).'.lock');
    $lock = fopen($path, 'c');
    expect($lock)->not->toBeFalse();
    flock($lock, LOCK_EX);
    try {
        expect(fn () => $this->seed(ClubPriceListSeeder::class))->toThrow(RuntimeException::class, 'Another club content seeder is running');
        expect(MembershipPlan::count())->toBe(0)->and(PriceListService::count())->toBe(0);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
});

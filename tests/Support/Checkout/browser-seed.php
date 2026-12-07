<?php

use App\Models\HeroSlide;
use App\Models\MediaAsset;
use App\Models\MembershipPlan;
use App\Models\NewsPost;
use App\Models\OfferTile;
use App\Models\PriceListCategory;
use App\Models\PriceListService;
use App\Models\RegulationVersion;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

touch('/tmp/activefit-checkout-browser.sqlite');
if (! is_dir('/tmp/activefit-checkout-browser-sessions')) {
    mkdir('/tmp/activefit-checkout-browser-sessions', 0700);
}
require __DIR__.'/browser-app.php';
Artisan::call('migrate:fresh', ['--force' => true]);
foreach (range(1, 6) as $position) {
    NewsPost::forceCreate(['title' => 'Aktualność testowa '.$position, 'slug' => 'aktualnosc-testowa-'.$position,
        'body' => '<p>Treść testowej aktualności.</p>', 'excerpt' => str_repeat('Opis testowej aktualności. ', $position === 2 ? 18 : 1),
        'is_published' => true, 'published_at' => now()->subDays($position)]);
}
foreach (['Ruch w Twoim rytmie', 'Zaplanuj swoją wizytę'] as $position => $title) {
    $path = 'cms/browser-slide-'.$position.'.png';
    Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1n8AAAAASUVORK5CYII='));
    $media = MediaAsset::forceCreate(['disk' => 'local', 'path' => $path, 'mime_type' => 'image/png', 'size_bytes' => 68, 'alt_text' => 'Zdjęcie testowe']);
    HeroSlide::forceCreate(['title' => $title, 'description' => $position === 0 ? str_repeat('Poznaj ofertę klubu i wybierz aktywność dla siebie. ', 35) : 'Sprawdź dostępne karnety.', 'media_asset_id' => $media->id, 'is_published' => true, 'sort_order' => $position]);
}
foreach (['Trening siłowy', 'Trening indywidualny', 'Trening aerobowy', 'Trening funkcjonalny', 'Gimnastyka korekcyjna', 'Nordic Walking', 'Fizjoterapia', 'Dermomasaż'] as $position => $title) {
    OfferTile::forceCreate(['title' => $title, 'short_description' => str_repeat('Poznaj możliwości treningu w naszym klubie. ', 12), 'is_published' => true, 'sort_order' => $position]);
}
MembershipPlan::factory()->create(['name' => 'Karnet miesięczny', 'price_grosz' => 16000, 'is_active' => true, 'is_public' => true]);
MembershipPlan::factory()->entries(8)->create(['name' => 'Karnet na 8 wejść', 'duration_months' => 2, 'price_grosz' => 12050, 'is_active' => true, 'is_public' => true]);
MembershipPlan::factory()->create(['name' => 'Ukryty karnet zabiegowy', 'category' => 'care', 'is_active' => true, 'is_public' => false]);
$hiddenService = new PriceListService;
$hiddenService->forceFill(['name' => 'Ukryty zabieg', 'category' => 'care', 'price_grosz' => 10000, 'is_published' => false, 'sort_order' => 0])->save();
foreach (range(1, 5) as $position) {
    PriceListCategory::forceCreate(['key' => 'browser-'.$position, 'name' => 'Kategoria testowa '.$position, 'is_published' => true, 'sort_order' => 20 + $position]);
    PriceListService::forceCreate(['name' => 'Usługa testowa '.$position, 'category' => 'browser-'.$position, 'price_grosz' => 10000, 'is_published' => true, 'sort_order' => 0]);
}
$version = new RegulationVersion;
$version->forceFill(['version_number' => 1, 'body' => '<p>Testowy regulamin zakupów.</p>', 'published_at' => now()->subMinute(), 'created_by_user_id' => User::factory()->admin()->create()->id])->save();
echo 'Disposable checkout browser fixtures ready.'.PHP_EOL;

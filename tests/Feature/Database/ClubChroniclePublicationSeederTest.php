<?php

use App\Models\AuditLog;
use App\Models\NewsPost;
use App\Models\User;
use Database\Seeders\ClubChroniclePublicationSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseMigrations::class);

beforeEach(function () {
    Mail::fake();
    Queue::fake();
    Http::preventStrayRequests();
    config(['bootstrap.admin.email' => null]);
    $this->admin = User::factory()->admin()->create();
    foreach (config('club-chronicle.legacy_slugs') as $position => $slug) {
        NewsPost::forceCreate(['title' => 'Archive '.$position, 'slug' => $slug, 'body' => '<p>Archived event</p>',
            'is_published' => $position > 43, 'published_at' => $position > 43 ? now()->subYear() : null]);
    }
});

test('explicit chronicle publication publishes all archive entries and hides only the reviewed demo idempotently', function () {
    $demo = NewsPost::forceCreate(['title' => 'test', 'slug' => 'test-01m7q0dwyfgrbw1fyeez6wn0e5', 'body' => '<p>Demo</p>', 'is_published' => true, 'published_at' => now()->subYear()]);
    $other = NewsPost::forceCreate(['title' => 'test', 'slug' => 'another-test', 'body' => '<p>Another post</p>', 'is_published' => false]);
    $oldDate = NewsPost::where('title', 'Archive 44')->sole()->published_at->toISOString();
    $this->seed(ClubChroniclePublicationSeeder::class);
    expect(NewsPost::where('is_published', true)->count())->toBe(53)
        ->and($demo->fresh()->is_published)->toBeFalse()
        ->and($other->fresh()->is_published)->toBeFalse()
        ->and(NewsPost::where('title', 'Archive 44')->sole()->published_at->toISOString())->toBe($oldDate)
        ->and(NewsPost::where('title', 'Archive 0')->sole()->published_at)->not->toBeNull()
        ->and(AuditLog::count())->toBe(45);
    $revisions = NewsPost::orderBy('id')->pluck('revision')->all();
    $this->seed(ClubChroniclePublicationSeeder::class);
    expect(NewsPost::orderBy('id')->pluck('revision')->all())->toBe($revisions)->and(AuditLog::count())->toBe(45);
    $this->get(route('public.news.index'))->assertInertia(fn (Assert $page) => $page
        ->where('posts.total', 53)->where('posts.data.0.title', 'Archive 0')->where('posts.data.1.title', 'Archive 1'));
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('chronicle publication rolls back all visibility changes when an archived body cannot be published', function () {
    NewsPost::where('title', 'Archive 1')->sole()->forceFill(['body' => ''])->save();
    try {
        $this->seed(ClubChroniclePublicationSeeder::class);
        test()->fail('An empty archive entry must prevent publication.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('body');
    }
    expect(NewsPost::where('is_published', true)->count())->toBe(9)->and(AuditLog::count())->toBe(0);
});

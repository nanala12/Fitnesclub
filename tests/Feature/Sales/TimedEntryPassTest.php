<?php

use App\Actions\Memberships\ActivateMembership;
use App\Actions\Memberships\ManageMembershipPlan;
use App\Actions\Memberships\RedeemMembershipEntry;
use App\Actions\Memberships\RenewPaidMembership;
use App\Actions\Orders\CreateOnlineOrder;
use App\Actions\Orders\CreateReceptionOrder;
use App\Actions\Payments\ConfirmReceptionPayment;
use App\Models\Membership;
use App\Models\MembershipAdjustment;
use App\Models\MembershipPlan;
use App\Models\Order;
use App\Models\RegulationVersion;
use App\Models\User;
use App\Services\Documents\MembershipPdfData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->admin = User::factory()->admin()->create();
    $this->travelTo(CarbonImmutable::parse('2027-01-30T23:30:00Z'));
});
function timedEntryPlan(User $actor, int $entries): MembershipPlan
{
    return app(ManageMembershipPlan::class)->save($actor, null, [
        'name' => 'Pakiet '.$entries, 'description' => null, 'category' => 'gym', 'kind' => 'entries',
        'price' => '165', 'included_entries' => $entries, 'duration_months' => null,
        'is_active' => true, 'is_public' => true, 'is_featured' => false, 'sort_order' => 0, 'revision' => 0,
    ]);
}
function timedEntrySale(User $actor, MembershipPlan $plan, array $extra = []): Order
{
    return app(CreateReceptionOrder::class)->handle($actor, [
        'request_id' => (string) Str::uuid(), 'membership_plan_id' => $plan->id, 'plan_revision' => $plan->revision ?? 0,
        'payment_method' => 'cash', 'for_other_person' => false,
        'purchaser' => ['first_name' => 'Anna', 'last_name' => 'Testowa', 'email' => 'entry@example.test', 'phone' => '555 334 333'],
        ...$extra,
    ]);
}

test('new entry package has purchased months and starts at first visit without consuming an entry', function (int $entries, int $months, string $expiry) {
    $plan = timedEntryPlan($this->admin, $entries);
    expect($plan->duration_months)->toBe($months);
    $order = timedEntrySale($this->admin, $plan);
    expect($order->plan_snapshot['duration_months'])->toBe($months);
    $member = app(ConfirmReceptionPayment::class)->handle($this->admin, $order->id);
    expect($member->starts_on)->toBeNull()->and($member->expires_on)->toBeNull()->and($member->entries_remaining)->toBe($entries);
    $pdf = MembershipPdfData::fromMembership($member, $order->fresh(), 'ActiveFit');
    expect($pdf->durationMonths)->toBe($months)->and($pdf->startsOn)->toBeNull();
    expect(view('documents.membership', ['document' => $pdf])->render())->not->toContain('Bez ograniczenia czasowego');
    $active = app(ActivateMembership::class)->handle($this->admin, $member->id);
    expect($active->starts_on->toDateString())->toBe('2027-01-31')->and($active->expires_on->toDateString())->toBe($expiry)
        ->and($active->entries_remaining)->toBe($entries)->and($active->entries()->count())->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2027-02-01T12:00:00Z'));
    expect(app(ActivateMembership::class)->handle($this->admin, $member->id)->expires_on->toDateString())->toBe($expiry);
})->with([[4, 1, '2027-02-28'], [8, 2, '2027-03-30']]);

test('timed entries work on the inclusive last day and expire with unused balance', function () {
    $plan = timedEntryPlan($this->admin, 4);
    $order = timedEntrySale($this->admin, $plan);
    $member = app(ConfirmReceptionPayment::class)->handle($this->admin, $order->id);
    app(ActivateMembership::class)->handle($this->admin, $member->id);
    $this->travelTo(CarbonImmutable::parse('2027-02-28T22:59:00Z'));
    app(RedeemMembershipEntry::class)->handle($this->admin, $member->id, (string) Str::uuid());
    expect($member->fresh()->entries_remaining)->toBe(3);
    $this->travelTo(CarbonImmutable::parse('2027-02-28T23:00:00Z'));
    expect(fn () => app(RedeemMembershipEntry::class)->handle($this->admin, $member->id, (string) Str::uuid()))->toThrow(ValidationException::class);
    expect($member->fresh()->entries_remaining)->toBe(3)->and($member->entries()->count())->toBe(1);
});

test('a further purchase is independent and never carries remaining entries', function () {
    $firstOrder = timedEntrySale($this->admin, timedEntryPlan($this->admin, 4));
    $first = app(ConfirmReceptionPayment::class)->handle($this->admin, $firstOrder->id);
    app(ActivateMembership::class)->handle($this->admin, $first->id);
    app(RedeemMembershipEntry::class)->handle($this->admin, $first->id, (string) Str::uuid());
    $secondOrder = timedEntrySale($this->admin, timedEntryPlan($this->admin, 8));
    $second = app(ConfirmReceptionPayment::class)->handle($this->admin, $secondOrder->id);
    expect($second->entries_remaining)->toBe(8)->and($second->starts_on)->toBeNull()->and($second->renewed_from_id)->toBeNull()
        ->and($second->renewal_root_membership_id)->toBeNull()->and($first->fresh()->entries_remaining)->toBe(3)
        ->and(MembershipAdjustment::count())->toBe(0)->and(Membership::count())->toBe(2);
    expect(fn () => app(RenewPaidMembership::class)->handle($this->admin, $secondOrder->id, $first->id))->toThrow(ValidationException::class);
    expect($first->fresh()->entries_remaining)->toBe(3)->and($second->fresh()->entries_remaining)->toBe(8);
});

test('new reception purchases cannot bind an entry renewal even for a legacy unlimited source', function () {
    $legacy = MembershipPlan::factory()->entries(8)->create(['is_active' => true]);
    $oldOrder = timedEntrySale($this->admin, $legacy);
    $source = app(ConfirmReceptionPayment::class)->handle($this->admin, $oldOrder->id);
    expect(fn () => timedEntrySale($this->admin, timedEntryPlan($this->admin, 8), ['renewal_source_membership_id' => $source->id]))
        ->toThrow(ValidationException::class);
});

test('online checkout snapshots the limited entry validity without issuing an unpaid pass', function () {
    $plan = timedEntryPlan($this->admin, 8);
    $regulation = RegulationVersion::forceCreate(['version_number' => 1, 'body' => '<p>Regulamin testowy</p>', 'published_at' => now(), 'created_by_user_id' => $this->admin->id]);
    $order = app(CreateOnlineOrder::class)->handle(null, [
        'membership_plan_id' => $plan->id, 'plan_revision' => 0, 'for_other_person' => false,
        'purchaser' => ['first_name' => 'Anna', 'last_name' => 'Testowa', 'email' => 'entry@example.test', 'phone' => '555 334 333'],
        'accept_regulations' => true, 'accepted_regulation_version_id' => $regulation->id,
    ]);
    expect($order->plan_snapshot['duration_months'])->toBe(2)->and($order->renewal_source_membership_id)->toBeNull()->and(Membership::count())->toBe(0);
});

test('other entry counts retain no monthly expiry and old purchased terms do not change', function () {
    expect(timedEntryPlan($this->admin, 1)->duration_months)->toBeNull()->and(timedEntryPlan($this->admin, 12)->duration_months)->toBeNull();
    $legacy = MembershipPlan::factory()->entries(8)->create(['is_active' => true]);
    $oldOrder = timedEntrySale($this->admin, $legacy);
    $member = app(ConfirmReceptionPayment::class)->handle($this->admin, $oldOrder->id);
    $legacy->forceFill(['duration_months' => 2])->save();
    expect(app(ActivateMembership::class)->handle($this->admin, $member->id)->expires_on)->toBeNull()
        ->and($member->fresh()->plan_snapshot['duration_months'])->toBeNull();
});

test('catalog update changes future terms and revisions without rewriting activated history', function () {
    $plan = MembershipPlan::factory()->entries(8)->create(['is_active' => true, 'revision' => 3,
        'description' => 'Karnet wejściowy bez ograniczenia czasowego — do wykorzystania wejść.']);
    $single = MembershipPlan::factory()->entries(1)->create();
    $order = timedEntrySale($this->admin, $plan);
    $member = app(ConfirmReceptionPayment::class)->handle($this->admin, $order->id);
    app(ActivateMembership::class)->handle($this->admin, $member->id);
    $before = $member->fresh()->getAttributes();
    $migration = require database_path('migrations/2026_12_01_000000_set_four_and_eight_entry_plan_validity.php');
    $migration->up();
    expect($plan->fresh()->duration_months)->toBe(2)->and($plan->fresh()->revision)->toBe(4)
        ->and($plan->fresh()->description)->toBeNull()->and($single->fresh()->duration_months)->toBeNull()
        ->and($member->fresh()->getAttributes())->toBe($before)->and($order->fresh()->plan_snapshot['duration_months'])->toBeNull();
    $newOrder = timedEntrySale($this->admin, $plan->fresh());
    expect($newOrder->plan_snapshot['duration_months'])->toBe(2);
});

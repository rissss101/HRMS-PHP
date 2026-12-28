<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

// New (28 Dec 2026): a one-way mileage claim may have up to 10 points; every leg is paid on its own.
class MileageStopsTest extends LocalDatabaseTestCase
{
    /** The breakdown claim.js sends for a trip with these leg distances. */
    private function trip(array $km, array $change = []): string
    {
        $name = fn (int $i) => 'Place '.chr(65 + $i);

        return json_encode($change + [
            'tripType' => 'ONE_WAY',
            'points' => array_map(fn ($i) => ['name' => $name($i), 'lat' => 3.1 + $i / 100, 'lng' => 101.6], range(0, count($km))),
            'legs' => array_map(fn ($i) => ['origin' => $name($i), 'destination' => $name($i + 1), 'distanceKm' => $km[$i], 'amount' => '999.00'], array_keys($km)),
        ]);
    }

    private function submit(User $user, string $breakdown, array $form = [])
    {
        return $this->actingAs($user, 'web')->post('/claims', $form + ['claimType' => 'MILEAGE', 'remarks' => 'A -> C', 'origin' => 'Wrong start', 'destination' => 'Wrong end',
            'tripDate' => today()->format('Y-m-d'), 'tripType' => 'ONE_WAY', 'totalDistance' => '1.00', 'amount' => '5000.00', 'tripBreakdown' => $breakdown]);
    }

    private function saved(User $user): object
    {
        return DB::table('claims')->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    public function test_the_legs_are_added_up_on_the_server_and_every_point_is_shown(): void
    {
        $boss = $this->staff(['role_id' => 2]);
        $user = $this->staff(['manager_id' => $boss->id]);
        // 12.31 x 0.65 = 8.0015 -> 8.00; 7.77 x 0.65 = 5.0505 -> 5.05; 0.93 x 0.65 = 0.6045 -> 0.60; plus RM 2.50 toll
        $this->submit($user, $this->trip(['12.31', '7.77', '0.93']), ['tollName' => ['Jelutong'], 'tollAmount' => ['2.50']])->assertSessionHas('message');

        $claim = $this->saved($user);
        $this->assertSame(['16.15', 21.01, 'Place A', 'Place D', 'ONE_WAY'], [$claim->amount, (float) $claim->total_distance, $claim->origin, $claim->destination, $claim->trip_type]);
        $this->assertSame(['8.00', '5.05', '0.60'], array_column(json_decode($claim->trip_breakdown, true)['legs'], 'amount'), 'the fares are calculated, not taken from the browser');

        $this->get('/claims')->assertOk()->assertSee('4 Points')->assertSee('data-distance-amount="13.65"', false);
        $this->app['auth']->forgetGuards();
        $this->actingAs($boss, 'web')->get('/approvals')->assertOk()->assertSee('4 Points, 3 Legs')->assertSee('Destination (Point D)')
            ->assertSeeInOrder(['Place A &rarr; Place B', '12.31 km', 'RM 8.00', 'Place B &rarr; Place C', '7.77 km', 'Place C &rarr; Place D', '0.93 km'], false);
    }

    public function test_ten_points_are_the_most_and_only_on_a_one_way_trip(): void
    {
        $user = $this->staff();
        $this->submit($user, $this->trip(array_fill(0, 10, '1.00')))->assertSessionHas('error', 'A trip can have at most 10 points.');
        $this->submit($user, $this->trip(['1.00', '2.00']), ['tripType' => 'ROUND_TRIP'])->assertSessionHas('error', 'Extra points can only be added to a one-way trip.');
        foreach ([['legs' => []], ['points' => [['name' => 'A'], ['name' => ''], ['name' => 'C']]], ['legs' => [['distanceKm' => '-5'], ['distanceKm' => '1']]], ['legs' => [['distanceKm' => 'far'], ['distanceKm' => '1']]]] as $bad) {
            $this->submit($user, $this->trip(['1.00', '2.00'], $bad))->assertSessionHas('error', 'The route could not be read. Please select the points again.');
        }
        $this->assertSame(0, DB::table('claims')->where('user_id', $user->id)->count());

        $this->submit($user, $this->trip(array_fill(0, 9, '1.00')))->assertSessionHas('message');
        $this->assertSame('5.85', $this->saved($user)->amount); // 9 x RM 0.65
    }

    public function test_editing_the_tolls_keeps_the_stops_and_names_are_escaped(): void
    {
        $user = $this->staff();
        $trip = json_decode($this->trip(['10.00', '20.00']), true);
        $trip['points'][1]['name'] = '<b>Shop</b>';
        $this->submit($user, json_encode($trip))->assertSessionHas('message');
        $before = $this->saved($user);

        $this->post('/claims/update', ['claimId' => (string) $before->id, 'claimType' => 'MILEAGE', 'amount' => '1.00', 'remarks' => 'Edited', 'linesEdited' => '1',
            'purchaseDate' => today()->format('Y-m-d'), 'location' => '', 'tollName' => ['Duke'], 'tollAmount' => ['3.00']])->assertSessionHas('message');
        $after = $this->saved($user);
        $this->assertSame(['22.50', $before->trip_breakdown], [$after->amount, $after->trip_breakdown]);
        $this->get('/claims')->assertDontSee('<b>Shop</b>', false);
    }
}

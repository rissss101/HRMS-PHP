{{-- New (28 Dec 2026), no Java original: every point of a one-way trip with stops, with the distance and fare of each leg.
     Shown to the approver under the route of a mileage claim; other trips show nothing. --}}
@php $legs = $claim->tripLegs(); @endphp
@if ($legs !== [])
    <div class="trip-legs bg-gray-50 p-3 rounded-lg border border-gray-200 text-sm">
        <span class="text-xs font-semibold text-gray-500 uppercase block mb-2">{{ count($legs) + 1 }} Points, {{ count($legs) }} Legs</span>
        <div class="space-y-2">
            @foreach ($legs as $i => $leg)
                <div class="flex justify-between items-start gap-3">
                    <span class="min-w-0 break-words text-gray-800"><strong>{{ chr(65 + $i) }} &rarr; {{ chr(66 + $i) }}</strong> &nbsp;{{ $leg['origin'] }} &rarr; {{ $leg['destination'] }}</span>
                    <span class="shrink-0 text-right font-bold text-gray-900">{{ $leg['distanceKm'] }} km<span class="block text-xs font-normal text-gray-500">RM {{ $leg['amount'] }}</span></span>
                </div>
            @endforeach
        </div>
    </div>
@endif

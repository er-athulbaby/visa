@if ($changes->isEmpty())
    <p class="text-sm text-gray-600">No changes yet.</p>
@else
    <ul class="divide-y divide-gray-100 text-sm">
        @foreach ($changes as $change)
            <li class="flex flex-wrap justify-between gap-2 py-2">
                <span><strong>{{ $labels[$change->key] ?? $change->key }}</strong> changed by {{ $change->user_name ?? 'a deleted user' }}</span>
                <time class="text-gray-600" datetime="{{ $change->created_at }}">{{ \Illuminate\Support\Carbon::parse($change->created_at)->setTimezone(config('visa.timezone'))->format('d M Y, H:i') }}</time>
            </li>
        @endforeach
    </ul>
@endif

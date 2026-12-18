@props(['leader', 'teams'])
<form method="POST" action="{{ route('superadmin.users.assign-team', $leader) }}" class="flex flex-wrap gap-2 mt-2">
    @csrf @method('PATCH')
    <select name="team_id" required aria-label="Tim {{ $leader->name }}"><option value="">Pilih tim</option>
        @foreach ($teams as $team)<option value="{{ $team->id }}" @selected($leader->team_id === $team->id)>{{ $team->name }}</option>@endforeach
    </select>
    <select name="marketing_channel" required aria-label="Channel {{ $leader->name }}">
        @foreach (\App\Models\User::allMarketingChannels() as $channel)<option value="{{ $channel }}" @selected(($leader->marketing_channel ?? 'toploker') === $channel)>{{ match ($channel) { 'topmatch' => 'Topmatch', 'kerja_malam' => 'Kerja Malam', default => 'Toploker' } }}</option>@endforeach
    </select>
    <button class="btn-subtle">Simpan Tim dan Channel</button>
</form>

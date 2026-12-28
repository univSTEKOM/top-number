<x-filament-panels::page>
    <x-filament::section :heading="$team->name">
        <dl class="leader-metrics">
            <div><dt>Stok aktif</dt><dd>{{ number_format($stock['contacts']) }}</dd></div>
            <div><dt>Stok siap copy</dt><dd>{{ number_format($stock['available']) }}</dd></div>
            <div><dt>Sudah dihubungi</dt><dd>{{ number_format($stock['contacted']) }}</dd></div>
            <div><dt>Sedang direservasi</dt><dd>{{ number_format($stock['reserved']) }}</dd></div>
        </dl>
        <x-filament::button tag="a" color="gray" :href="\App\Filament\Leader\Pages\LeaderStock::getUrl(panel: 'leader')">Buka stok tim</x-filament::button>
    </x-filament::section>

    <div class="leader-grid">
        <x-filament::section heading="Marketing Utama">
            <ul class="leader-list">
                @foreach ($leaders as $member)
                    <li class="leader-row">
                        <span>{{ $member->name }}</span>
                        <span>{{ in_array($member->effectiveMarketingChannel(), \App\Models\User::allMarketingChannels(), true) ? $member->marketingChannelLabel() : 'Channel perlu diperiksa' }}</span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
        <x-filament::section heading="Asisten Marketing">
            <ul class="leader-list">
                @forelse ($assistants as $member)
                    <li class="leader-row"><span>{{ $member->name }}</span></li>
                @empty
                    <li class="leader-muted">Belum ada asisten yang ditugaskan.</li>
                @endforelse
            </ul>
        </x-filament::section>
    </div>
</x-filament-panels::page>

<x-filament-widgets::widget>
    <section class="owner-hero" aria-labelledby="owner-welcome-title">
        <div class="owner-hero-copy">
            <p class="owner-hero-eyebrow">Dashboard Global Owner</p>
            <h2 id="owner-welcome-title">Selamat datang kembali!</h2>
            <p>Pantau performa, stok, kontak, dan aktivitas seluruh team Top Number dalam satu dashboard yang terintegrasi.</p>
        </div>
        <div class="owner-hero-art" aria-hidden="true">
            <div class="owner-hero-back"><i></i><i></i><i></i></div>
            <div class="owner-hero-chart"><i></i><i></i><i></i><i></i><span></span></div>
        </div>
    </section>
    <div class="owner-context" aria-label="Konteks periode dashboard">
        <span><x-filament::icon icon="heroicon-o-calendar-days" aria-hidden="true" /> Periode stok aktif: <strong>{{ \App\Models\Contact::activePeriodKey() }}</strong></span>
        <span><x-filament::icon icon="heroicon-o-chart-bar" aria-hidden="true" /> Aktivitas: <strong>14 hari terakhir</strong></span>
    </div>
</x-filament-widgets::widget>

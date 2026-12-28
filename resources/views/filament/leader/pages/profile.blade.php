<x-filament-panels::page>
    @if (session('status') === 'profile-updated')
        <p class="leader-success" role="status">Profil diperbarui.</p>
    @elseif (session('status') === 'password-updated')
        <p class="leader-success" role="status">Kata sandi diperbarui.</p>
    @endif
    @foreach ([$errors->getBag('default'), $errors->getBag('updatePassword'), $errors->getBag('userDeletion')] as $bag)
        @if ($bag->any())
            <ul role="alert" class="leader-errors">
                @foreach ($bag->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
    @endforeach

    <x-filament::section heading="Informasi profil">
        <p class="leader-muted">{{ $leader->team->name }} · {{ $leader->marketingChannelLabel() }}</p>
        <form method="POST" action="{{ route('profile.update', ['panel' => 'leader']) }}" class="leader-fields">
            @csrf
            @method('PATCH')
            <label>
                <span>Nama</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="text" name="name" maxlength="255" :value="old('name', $leader->name)" autocomplete="name" required />
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Email</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="email" name="email" maxlength="255" :value="old('email', $leader->email)" autocomplete="email" required />
                </x-filament::input.wrapper>
            </label>
            <div class="leader-actions"><x-filament::button type="submit">Simpan profil</x-filament::button></div>
        </form>
    </x-filament::section>

    <x-filament::section heading="Ubah kata sandi">
        <form method="POST" action="{{ route('password.update') }}" class="leader-fields">
            @csrf
            @method('PUT')
            <label>
                <span>Kata sandi saat ini</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="password" name="current_password" autocomplete="current-password" required />
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Kata sandi baru</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="password" name="password" autocomplete="new-password" required />
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Konfirmasi kata sandi baru</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="password" name="password_confirmation" autocomplete="new-password" required />
                </x-filament::input.wrapper>
            </label>
            <div class="leader-actions"><x-filament::button type="submit">Simpan kata sandi</x-filament::button></div>
        </form>
    </x-filament::section>

    <x-filament::section heading="Hapus akun">
        <x-filament::modal heading="Hapus akun Anda?" description="Penghapusan akun bersifat permanen. Masukkan kata sandi untuk mengonfirmasi.">
            <x-slot name="trigger">
                <x-filament::button color="danger">Hapus akun</x-filament::button>
            </x-slot>
            <form method="POST" action="{{ route('profile.destroy') }}" class="leader-fields">
                @csrf
                @method('DELETE')
                <label class="leader-field-full">
                    <span>Kata sandi saat ini</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="password" name="password" autocomplete="current-password" required />
                    </x-filament::input.wrapper>
                </label>
                <div class="leader-actions"><x-filament::button type="submit" color="danger">Hapus akun permanen</x-filament::button></div>
            </form>
        </x-filament::modal>
    </x-filament::section>
</x-filament-panels::page>

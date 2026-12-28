<x-filament-panels::page>
    @if (session('status') === 'profile-updated')
        <p role="status">Profil diperbarui.</p>
    @elseif (session('status') === 'password-updated')
        <p role="status">Kata sandi diperbarui.</p>
    @endif

    <x-filament::section heading="Informasi profil">
        <form method="POST" action="{{ route('subleader.profile.update') }}" style="display: grid; gap: 1rem; max-width: 32rem;">
            @csrf
            @method('PATCH')
            <label>
                Nama
                <x-filament::input.wrapper :valid="! $errors->has('name')">
                    <x-filament::input type="text" name="name" maxlength="255" :value="old('name', $assistant->name)" autocomplete="name" required />
                </x-filament::input.wrapper>
                @error('name') <p role="alert">{{ $message }}</p> @enderror
            </label>
            <label>
                Email
                <x-filament::input.wrapper :valid="! $errors->has('email')">
                    <x-filament::input type="email" name="email" maxlength="255" :value="old('email', $assistant->email)" autocomplete="email" required />
                </x-filament::input.wrapper>
                @error('email') <p role="alert">{{ $message }}</p> @enderror
            </label>
            <div><x-filament::button type="submit">Simpan profil</x-filament::button></div>
        </form>
    </x-filament::section>

    <x-filament::section heading="Ubah kata sandi">
        <form method="POST" action="{{ route('subleader.password.update') }}" style="display: grid; gap: 1rem; max-width: 32rem;">
            @csrf
            @method('PUT')
            <label>
                Kata sandi saat ini
                <x-filament::input.wrapper :valid="! $errors->updatePassword->has('current_password')">
                    <x-filament::input type="password" name="current_password" autocomplete="current-password" required />
                </x-filament::input.wrapper>
                @error('current_password', 'updatePassword') <p role="alert">{{ $message }}</p> @enderror
            </label>
            <label>
                Kata sandi baru
                <x-filament::input.wrapper :valid="! $errors->updatePassword->has('password')">
                    <x-filament::input type="password" name="password" autocomplete="new-password" required />
                </x-filament::input.wrapper>
                @error('password', 'updatePassword') <p role="alert">{{ $message }}</p> @enderror
            </label>
            <label>
                Konfirmasi kata sandi baru
                <x-filament::input.wrapper>
                    <x-filament::input type="password" name="password_confirmation" autocomplete="new-password" required />
                </x-filament::input.wrapper>
            </label>
            <div><x-filament::button type="submit">Simpan kata sandi</x-filament::button></div>
        </form>
    </x-filament::section>

    <x-filament::section heading="Hapus akun">
        @foreach ($errors->userDeletion->all() as $message)
            <p role="alert">{{ $message }}</p>
        @endforeach
        <x-filament::modal heading="Hapus akun Anda?" description="Penghapusan akun bersifat permanen. Masukkan kata sandi untuk mengonfirmasi.">
            <x-slot name="trigger">
                <x-filament::button color="danger">Hapus akun</x-filament::button>
            </x-slot>
            <form method="POST" action="{{ route('subleader.profile.destroy') }}" style="display: grid; gap: 1rem;">
                @csrf
                @method('DELETE')
                <label>
                    Kata sandi saat ini
                    <x-filament::input.wrapper>
                        <x-filament::input type="password" name="password" autocomplete="current-password" required />
                    </x-filament::input.wrapper>
                </label>
                <div><x-filament::button type="submit" color="danger">Hapus akun permanen</x-filament::button></div>
            </form>
        </x-filament::modal>
    </x-filament::section>
</x-filament-panels::page>

@if (session('success'))
    <p role="status" class="leader-success">{{ session('success') }}</p>
@endif
@if ($errors->any())
    <ul role="alert" class="leader-errors">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

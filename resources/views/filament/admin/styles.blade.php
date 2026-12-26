@include('filament.owner.styles')
<style>
    .admin-quick-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
    }

    @media (min-width: 768px) {
        .admin-quick-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
</style>

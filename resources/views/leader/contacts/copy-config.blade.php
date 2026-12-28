<script type="application/json" id="contact-copy-config">{!! json_encode([
    'prepareUrl' => route('leader.contacts.copy.prepare'),
    'baseUrl' => url('/leader/contacts/copy'),
    'storageKey' => 'rekap-copy-' . auth()->id(),
    'pending' => $pendingBatches->map(fn ($batch) => ['id' => $batch->id, 'status' => $batch->status, 'ids' => $batch->items->pluck('original_contact_id')->map(fn ($id) => (int) $id)->all()])->all(),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

<div class="space-y-4">
    <p class="text-sm">The original image and its upload record are immutable. Every correction is retained in the history below.</p>
    @foreach($revisions as $revision)
        <section class="rounded-lg border p-4" aria-label="Metadata revision {{ $revision->revision_number }}">
            <p class="font-semibold">Version {{ $revision->revision_number }} · {{ $revision->created_at?->format('d M Y H:i') }}</p>
            <p class="text-sm">Edited by {{ $revision->creator?->name ?? 'Unknown editor' }}</p>
            <dl class="mt-2 text-sm">
                <dt class="font-semibold">Title</dt><dd>{{ $revision->title }}</dd>
                <dt class="font-semibold">Alternative description</dt><dd>{{ $revision->alt_text }}</dd>
                <dt class="font-semibold">Credit</dt><dd>{{ $revision->credit ?: 'Not supplied' }}</dd>
            </dl>
        </section>
    @endforeach
    <section class="rounded-lg border p-4" aria-label="Original media metadata">
        <p class="font-semibold">Original uploaded details</p>
        <dl class="mt-2 text-sm">
            <dt class="font-semibold">Title</dt><dd>{{ $asset->title }}</dd>
            <dt class="font-semibold">Alternative description</dt><dd>{{ $asset->alt_text }}</dd>
            <dt class="font-semibold">Credit</dt><dd>{{ $asset->credit ?: 'Not supplied' }}</dd>
        </dl>
    </section>
    @if($revisions->count() === 50)
        <p class="text-sm">Showing the 50 most recent corrections.</p>
    @endif
</div>

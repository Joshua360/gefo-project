<div class="stack document-list">
@forelse ($documents as $document)
<article class="card list-card"><div class="document-icon" aria-hidden="true"><svg viewBox="0 0 32 38" width="27" height="32" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M6 2h13l7 7v27H6z M19 2v8h7 M11 18h10 M11 24h10 M11 30h7"/></svg></div><div class="document-info"><span class="kicker">{{ $document->category }}</span><h3>{{ $document->title }}</h3><p>{{ $document->projectGefId ?? 'Portfolio-wide' }} · {{ $document->publishedAt ?? 'No publication date' }}</p></div><span class="pill neutral">Preview · file not connected</span></article>
@empty <div class="empty"><h3>No matching public document records</h3><p>Try a different search term.</p></div> @endforelse</div>

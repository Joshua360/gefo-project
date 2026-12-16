@php($art = \App\Shared\BrandAssets::projectImage($project->focalAreas[0] ?? ''))
<article class="card project-card">
    <a class="project-image" href="{{ route('gef.portal.projects.show', $project->gefId) }}" aria-label="View {{ $project->title }}"><img src="{{ \App\Shared\BrandAssets::image($art) }}" alt="" loading="lazy" decoding="async"><span class="image-label">Illustrative image</span><span class="image-cycle">{{ $project->cycle }}</span></a>
    <div class="project-body"><div class="meta"><span class="eyebrow">{{ $project->gefId }}</span><span class="pill {{ $project->implementationStatus ? '' : 'neutral' }}">{{ $project->implementationStatus ?? 'Status unavailable' }}</span></div>
    <h3><a href="{{ route('gef.portal.projects.show', $project->gefId) }}">{{ $project->title }}</a></h3><p>{{ $project->description }}</p>
    <dl class="small-dl"><dt>Focal areas</dt><dd>{{ implode(', ', $project->focalAreas) }}</dd><dt>Implementing agency</dt><dd>{{ implode(', ', $project->implementingAgencies) }}</dd></dl>
    <a class="text-link card-link" href="{{ route('gef.portal.projects.show', $project->gefId) }}">View project <span aria-hidden="true"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></a></div>
</article>

@extends('gef-demo-auth::layout')
@section('title', 'Project portfolio')
@section('content')
<section class="workspace-heading"><div><p class="eyebrow">F01 · PROJECTS</p><h1>Project portfolio</h1><p class="muted">Browse public catalogue records through the shared project data contract.</p></div><a class="button secondary" href="{{ route('gef.portal.projects.index') }}">Public directory ↗</a></section>
<div class="notice"><strong>Assignment integration pending.</strong> These are public sample catalogue records, not projects assigned to your account. No private project access is granted.</div>
<section class="panel" data-filter-panel><div class="panel-head"><div><h2>Available catalogue records</h2><p>{{ count($projects) }} records in the current catalogue</p></div><label class="search-field"><span class="sr-only">Filter projects</span><input type="search" placeholder="Find a project or GEF ID" data-filter></label></div><div class="table-wrap"><table><thead><tr><th>Project</th><th>Cycle</th><th>Approval stage</th><th>Implementation</th><th>Action</th></tr></thead><tbody>
@forelse ($projects as $project)<tr data-filter-row><td><strong>{{ $project->title }}</strong><small>{{ $project->gefId }}</small></td><td>{{ $project->cycle }}</td><td>{{ $project->approvalStage }}</td><td>{{ $project->implementationStatus ?? 'Unavailable' }}</td><td><a class="text-link" href="{{ route('gef.portal.projects.show', ['gefId'=>$project->gefId]) }}">View ↗</a></td></tr>@empty<tr><td colspan="5">No public projects available.</td></tr>@endforelse
</tbody></table></div><p class="empty-filter" data-filter-empty hidden>No matching records.</p></section>
@endsection

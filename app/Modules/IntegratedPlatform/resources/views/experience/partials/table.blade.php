<div class="exp-table-ui" data-exp-grid>
    <div class="exp-filters">
        <div class="exp-search-group"><label for="exp-query">Search demonstration records</label><input id="exp-query" data-exp-query type="search" placeholder="Search title, reference or metadata" autocomplete="off"></div>
        @if(!empty($screenData['filters']))
            <div class="exp-filter-group"><label for="exp-filter">Filter status</label><select id="exp-filter" data-exp-filter><option value="">All statuses</option>@foreach($screenData['filters'] as $filter)<option value="{{ $filter }}">{{ $filter }}</option>@endforeach</select></div>
        @endif
        <button class="exp-clear-filter" type="button" data-exp-clear>Reset</button>
    </div>
    <div class="exp-scrollable"><table class="exp-data-table"><thead><tr>@foreach($screenData['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead><tbody>
        @foreach($screenData['rows'] as $row)
            <tr data-exp-item data-exp-status="{{ $row['status'] ?? '' }}">
                @foreach($row['cells'] as $cell)
                    <td>
                        @if($loop->first && !empty($row['record']))
                            <a class="exp-record-link" href="{{ route('gef.platform.section', ['module'=>$activeModule,'section'=>$activeSection,'record'=>$row['record']]) }}#record-detail">{{ $cell }} <span aria-hidden="true">↗</span></a>
                        @elseif($loop->last && !empty($row['status']))
                            <span class="exp-state-pill">{{ $cell }}</span>
                        @else
                            {{ $cell }}
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody></table></div>
    <div class="exp-table-footer"><span data-exp-count role="status" aria-live="polite">{{ count($screenData['rows']) }} demonstration records</span><span>Read-only · data does not represent actual GEF records</span></div>
    <p class="exp-empty" data-exp-empty hidden>No demonstration records match your search. Clear the filters to view all examples.</p>
</div>

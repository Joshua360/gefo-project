<div class="exp-form-intro"><span class="exp-form-icon" aria-hidden="true">▤</span><div><strong>Form structure preview</strong><p>Inputs are deliberately disabled. This screen demonstrates the data-entry journey, not a working submission endpoint.</p></div></div>
<form class="exp-data-entry" aria-label="Preview-only form" onsubmit="return false;">
    @foreach($screenData['groups'] as $group)
        <fieldset disabled><legend>{{ $group['title'] }}</legend><div class="exp-form-fields">
            @foreach($group['fields'] as $field)
                <div class="exp-field {{ ($field['type'] ?? '') === 'textarea' ? 'exp-field-wide' : '' }}"><label for="exp-field-{{ $loop->parent->iteration }}-{{ $loop->iteration }}">{{ $field['label'] }}</label>
                    @if(($field['type'] ?? '') === 'textarea')
                        <textarea id="exp-field-{{ $loop->parent->iteration }}-{{ $loop->iteration }}" rows="3" placeholder="{{ $field['placeholder'] }}"></textarea>
                    @elseif(($field['type'] ?? '') === 'select')
                        <select id="exp-field-{{ $loop->parent->iteration }}-{{ $loop->iteration }}"><option>{{ $field['placeholder'] }}</option>@foreach($field['options'] as $option)<option>{{ $option }}</option>@endforeach</select>
                    @elseif(($field['type'] ?? '') === 'file')
                        <input id="exp-field-{{ $loop->parent->iteration }}-{{ $loop->iteration }}" type="file" aria-describedby="exp-form-readonly"><small>{{ $field['placeholder'] }}</small>
                    @else
                        <input id="exp-field-{{ $loop->parent->iteration }}-{{ $loop->iteration }}" type="text" placeholder="{{ $field['placeholder'] }}">
                    @endif
                </div>
            @endforeach
        </div></fieldset>
    @endforeach
    <p class="exp-form-locked" id="exp-form-readonly">No changes are stored. Data validation, persistence and approval will be delivered during the corresponding backend phase.</p>
    <button class="exp-button exp-button-muted" type="button" disabled>Save record · unavailable in preview</button>
</form>

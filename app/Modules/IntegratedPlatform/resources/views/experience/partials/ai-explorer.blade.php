<div class="exp-sx-ai" data-exp-ai>
    <div class="exp-sx-ai-banner"><span class="exp-sx-ai-symbol" aria-hidden="true">✦</span><div><strong>Evidence-first discovery</strong><p>Select a scripted example to see the proposed answer, limitations and links to sample sources. This is not a live chatbot.</p></div><span class="exp-sx-ai-label">STATIC DEMO</span></div>
    <div class="exp-sx-ai-layout">
        <div class="exp-sx-ai-questions">
            <h3>Explore an example question</h3>
            <div role="tablist" aria-label="Sample AI discovery questions" aria-orientation="vertical">
                @foreach($screenData['questions'] as $question)
                    <button type="button" class="exp-sx-question" role="tab" id="exp-sx-tab-{{ $question['id'] }}" aria-controls="exp-sx-answer-{{ $question['id'] }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" data-exp-ai-question="{{ $question['id'] }}"><span>{{ sprintf('%02d', $loop->iteration) }}</span>{{ $question['question'] }}</button>
                @endforeach
            </div>
        </div>
        <div class="exp-sx-ai-answers">
            @foreach($screenData['questions'] as $question)
                <section class="exp-sx-ai-answer" id="exp-sx-answer-{{ $question['id'] }}" role="tabpanel" tabindex="0" aria-labelledby="exp-sx-tab-{{ $question['id'] }}" data-exp-ai-answer="{{ $question['id'] }}" @if(!$loop->first) hidden @endif>
                    <span class="exp-sx-ai-eyebrow">ILLUSTRATIVE RESPONSE · NO MODEL INVOCATION</span>
                    <h3>{{ $question['question'] }}</h3>
                    <p>{{ $question['answer'] }}</p>
                    <div class="exp-sx-evidence"><strong>Explore example source screens</strong><div>
                        @foreach($question['evidence'] as $source)
                            <a href="{{ route('gef.platform.section', ['module'=>$source['module'],'section'=>$source['section']]) }}">{{ $source['label'] }} <span aria-hidden="true">↗</span></a>
                        @endforeach
                    </div></div>
                    <p class="exp-sx-answer-note">{{ $question['footnote'] }}</p>
                </section>
            @endforeach
        </div>
    </div>
    <div class="exp-sx-ai-footer">When Analytics & intelligence is connected to an approved AI service, production answers must respect Identity & administration permissions, cite authorised evidence, distinguish facts from inference and record appropriate audit events.</div>
</div>

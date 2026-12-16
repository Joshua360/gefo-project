<x-filament-widgets::widget>
    <div class="gef-overview">
        <section class="gef-welcome" aria-labelledby="gef-welcome-title">
            <div class="gef-welcome-copy">
                <div class="gef-eyebrow"><span></span> GEF NATIONAL PORTAL / F06</div>
                <h2 id="gef-welcome-title">Content administration</h2>
                <p>Manage the public portal, maintain editorial content and review publication activity from one workspace.</p>
                <div class="gef-welcome-actions">
                    @foreach ($quickActions as $action)
                        <a class="gef-button gef-button-primary" href="{{ $action['url'] }}"><x-filament::icon icon="heroicon-o-plus" />{{ $action['label'] }}</a>
                    @endforeach
                    <a class="gef-button gef-button-outline" href="{{ url('/portal') }}" target="_blank" rel="noopener noreferrer">View public portal <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" /></a>
                </div>
            </div>
            <div class="gef-welcome-aside">
                <span class="gef-aside-label">EDITORIAL WORKSPACE</span>
                <strong>{{ now()->format('d M Y') }}</strong>
                <span>Content and publication overview</span>
            </div>
        </section>
        @if (count($metrics))
            <section aria-labelledby="gef-metrics-title">
                <div class="gef-section-head"><div><h2 id="gef-metrics-title">Content overview</h2><p>Current records in the CMS</p></div></div>
                <div class="gef-metrics">
                    @foreach ($metrics as $metric)
                        <a href="{{ $metric['url'] }}" class="gef-metric">
                            <div class="gef-metric-top"><span>{{ $metric['label'] }}</span><span class="gef-metric-icon gef-tone-{{ $metric['tone'] }}"><x-filament::icon :icon="$metric['icon']" /></span></div>
                            <strong>{{ number_format($metric['total']) }}</strong>
                            <div class="gef-metric-bottom"><span>{{ $metric['detail'] }}</span><x-filament::icon icon="heroicon-o-arrow-right" /></div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
        <div class="gef-workspace-grid">
            <section class="gef-panel" aria-labelledby="gef-tools-title">
                <div class="gef-section-head"><div><h2 id="gef-tools-title">Manage your website</h2><p>Choose a section to continue working.</p></div></div>
                <div class="gef-tools">
                    @forelse ($links as $link)
                        <a href="{{ $link['url'] }}" class="gef-tool">
                            <span class="gef-tool-icon"><x-filament::icon :icon="$link['icon']" /></span>
                            <span class="gef-tool-copy"><strong>{{ $link['label'] }}</strong><span>{{ $link['description'] }}</span></span>
                            <x-filament::icon icon="heroicon-o-chevron-right" class="gef-tool-arrow" />
                        </a>
                    @empty
                        <p class="gef-empty">No editorial sections are available to this account.</p>
                    @endforelse
                </div>
            </section>
            @if ($auditUrl)
                <section class="gef-panel" aria-labelledby="gef-activity-title">
                    <div class="gef-section-head"><div><h2 id="gef-activity-title">Recent activity</h2><p>Latest recorded editorial events</p></div><a class="gef-text-link" href="{{ $auditUrl }}">View audit <span aria-hidden="true">→</span></a></div>
                    <div class="gef-activity">
                        @forelse ($activity as $event)
                            <div class="gef-event">
                                <span class="gef-event-dot" aria-hidden="true"></span>
                                <div><strong>{{ $event['action'] }}</strong><p>{{ $event['subject'] }}</p><time>{{ $event['time'] }}</time></div>
                            </div>
                        @empty
                            <p class="gef-empty">No editorial activity has been recorded yet.</p>
                        @endforelse
                    </div>
                </section>
            @endif
        </div>
        <div class="gef-footnote"><x-filament::icon icon="heroicon-o-shield-check" /><span>Drafts remain private. Publication and access continue to follow the existing local CMS controls.</span></div>
    </div>
</x-filament-widgets::widget>

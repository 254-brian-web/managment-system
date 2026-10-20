<section class="panel bulk-member-operations" aria-labelledby="bulk-member-operations-title">
    <div class="panel-heading">
        <div>
            <h2 id="bulk-member-operations-title">Bulk Member Operations</h2>
            <p class="muted">Import a CSV member register or export the member list. Active member-list filters are preserved in the export.</p>
        </div>
        <div class="heading-actions">
            <a class="button button-primary" href="{{ route('members.import') }}">Import Members (CSV)</a>
            <a class="button button-secondary" href="{{ route('members.export', request()->only(['search', 'status', 'sort', 'direction'])) }}">Export Members (CSV)</a>
        </div>
    </div>
</section>

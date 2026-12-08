{{-- Expects $db from DatabaseTransfer::current(). --}}
<dl class="facts">
    <dt>{{ __('admin.database.driver') }}</dt>
    <dd>{{ ['sqlite' => 'SQLite', 'mysql' => 'MySQL', 'mariadb' => 'MariaDB'][$db['driver']] ?? $db['driver'] }}</dd>
    <dt>{{ __('admin.database.location') }}</dt>
    <dd><code>{{ $db['location'] }}</code></dd>
    @if ($db['size'] !== null)
        <dt>{{ __('admin.database.size') }}</dt>
        <dd>{{ number_format($db['size'] / 1048576, 2) }} MB</dd>
    @endif
    <dt>{{ __('admin.database.contents') }}</dt>
    <dd>{{ __('admin.database.tables_rows', ['tables' => $db['tables'], 'rows' => number_format($db['rows'])]) }}</dd>
</dl>

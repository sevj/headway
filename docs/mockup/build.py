"""Builds screens.html, the Headway screens mockup, from switchyard-ui's real stylesheet and icons.

Run: python build.py (writes screens.html next to this file).
"""
import pathlib
import re

HERE = pathlib.Path(__file__).parent
UI = HERE / '../../../switchyard-ui/public'
CSS_HREF = '../../../switchyard-ui/public/switchyard.css'

icons = (UI / 'icons.svg').read_text(encoding='utf-8')
symbols = '\n'.join(re.findall(r'<symbol.*?</symbol>', icons, re.S))


def ic(name, sm=True):
    return f'<svg class="sy-icon{" sm" if sm else ""}" aria-hidden="true"><use href="#{name}"></use></svg>'


MARK_HW = ('<svg class="mk-mark" width="{s}" height="{s}" viewBox="0 0 24 24" aria-hidden="true">'
           '<rect x="3" y="3" width="18" height="18" style="fill:none;stroke:var(--sy-text);stroke-width:2"></rect>'
           '<path d="M12 7v5h5" style="fill:none;stroke:var(--sy-accent);stroke-width:2.4"></path></svg>')
MARK_FLUXX = ('<svg class="mk-mark" width="{s}" height="{s}" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="3" width="7" height="7" style="fill:var(--sy-text)"></rect>'
              '<rect x="15" y="14" width="7" height="7" style="fill:var(--sy-accent)"></rect><path d="M9 6.5h4.5a2 2 0 0 1 2 2V14" style="fill:none;stroke:var(--sy-accent);stroke-width:2"></path>'
              '<rect x="2" y="14" width="7" height="7" style="fill:none;stroke:var(--sy-edge);stroke-width:1.5"></rect></svg>')
MARK_TB = ('<svg class="mk-mark" width="{s}" height="{s}" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="3" height="16" style="fill:var(--sy-text)"></rect>'
           '<rect x="5" y="6" width="18" height="5" style="fill:var(--sy-accent)"></rect><path d="M8 6h3l-2.5 5h-3zM15 6h3l-2.5 5h-3z" style="fill:var(--sy-side)"></path></svg>')
MARK_SY = ('<svg class="mk-mark" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke-width="1.6" aria-hidden="true">'
           '<path d="M1 4h14M1 12h6c3 0 5-8 8-8" style="stroke:var(--sy-accent)"></path><path d="M1 12h14" style="stroke:var(--sy-edge)"></path></svg>')


def bar():
    return f'''<header class="sy-bar">
<a class="sy-bar-brand" href="#jobs">{MARK_SY}SWITCHYARD</a>
<details class="sy-launcher" data-menu><summary class="sy-launch">{ic('grid')}Products</summary><div class="sy-menu" role="menu" aria-label="Products"><div class="lbl">Installed products</div>
<a href="#jobs" role="menuitem">{MARK_FLUXX.format(s=24)}<span style="display:flex;flex-direction:column;gap:2px"><b style="font-weight:600">fluxx</b><small class="sy-mu">1 run in progress · 1 failed</small></span></a>
<a href="#jobs" role="menuitem">{MARK_TB.format(s=24)}<span style="display:flex;flex-direction:column;gap:2px"><b style="font-weight:600">tollbooth</b><small class="sy-mu">error rate 7.9 % on catalog</small></span></a>
<a href="#jobs" role="menuitem" aria-current="page">{MARK_HW.format(s=24)}<span style="display:flex;flex-direction:column;gap:2px"><b style="font-weight:600">headway</b><small class="sy-mu">next run 14:08 · 1 missed</small></span></a></div></details>
<a class="sy-bar-search" href="#jobs">{ic('search')}Search the suite<kbd>Ctrl K</kbd></a>
<a class="sy-bar-health" href="#health"><span class="sy-dot warning"></span>3 warnings</a>
<details class="sy-user" data-menu><summary class="sy-bar-user"><span class="sy-avatar">OP</span>ops@demo.test</summary></details>
</header>'''


NAV = [
    ('jobs', 'clock', 'Jobs', '<span class="count">9</span>'),
    ('today', 'chart', 'Today', ''),
    ('executions', 'list', 'Executions', '<span class="count bad">2</span>'),
    ('health', 'pulse', 'Health', '<span class="count warning">2</span>'),
]


def side(current):
    items = ''.join(
        f'<a class="sy-nav{" on" if key == current else ""}" href="#{key}"{" aria-current=\"page\"" if key == current else ""}>{ic(icon, False)}{label}{count}</a>\n'
        for key, icon, label, count in NAV)
    return f'''<nav class="sy-side" aria-label="headway">
<a class="sy-brand" href="#jobs">{MARK_HW.format(s=22)}<span>headway</span></a>
{items}<div class="sy-side-foot">
<div class="state"><span class="sy-dot ok"></span>scheduler worker · tick 4 s ago</div>
<div>headway 0.1 · symfony 8.2</div>
</div>
</nav>'''


def top(crumbs, search=None):
    parts = []
    for i, (label, href) in enumerate(crumbs):
        if i == len(crumbs) - 1:
            parts.append(f'<span class="here">{label}</span>')
        else:
            parts.append(f'<a href="{href}">{label}</a> <span class="slash">/</span> ')
    s = ''
    if search:
        s = f'<label class="sy-search">{ic("filter")}<span class="sy-sr">{search}</span><input placeholder="{search}" autocomplete="off"><span class="sy-kbd">/</span></label>'
    env = '<span class="sy-env"' + ('' if search else ' style="margin-left:auto"') + '><span class="sy-dot running"></span>prod</span>'
    return f'<div class="sy-top"><div class="sy-crumbs">{"".join(parts)}</div>{s}{env}</div>'


def frame(current, body, tall=False):
    return f'''<div class="mk-frame{" tall" if tall else ""}">
{bar()}
<div class="sy-app">
{side(current)}
<main class="sy-main">
{body}
</main>
</div>
</div>'''


def section(anchor, title, path, intro):
    return f'<section class="mk-sec" id="{anchor}"><h2>{title} <span class="mk-pill">{path}</span></h2><p>{intro}</p></section>'


def ask(items):
    lis = ''.join(f'<li>{i}</li>' for i in items)
    return f'<div class="mk-sec" style="padding-top:0"><div class="mk-ask"><b>To decide:</b><ol>{lis}</ol></div></div>'


# ---------------------------------------------------------------- statuses
TONES = {
    'succeeded': ('ok', 'SUCCEEDED'),
    'failed': ('bad', 'FAILED'),
    'running': ('running', 'RUNNING'),
    'scheduled': ('neutral', 'SCHEDULED'),
    'missed': ('warning', 'MISSED'),
    'skipped_overlap': ('info', 'SKIPPED · OVERLAP'),
    'too_long': ('warning striped', 'TOO LONG'),
    'cancelled': ('off', 'CANCELLED'),
    'paused': ('off', 'PAUSED'),
}


def badge(status):
    tone, label = TONES[status]
    return f'<span class="sy-badge {tone}">{label}</span>'


def dot(status):
    return f'<span class="sy-dot {TONES[status][0].split()[0]}"></span>'


STRIP_CODES = {'o': 'ok', 'b': 'bad', 'w': 'warning', 'i': 'info', 'r': 'running', 'f': 'off', '.': 'empty'}


def strip(code):
    cells = ''.join(f'<i class="{STRIP_CODES[c]}"></i>' for c in code)
    return f'<span class="hw-strip" role="img" aria-label="last {len(code)} runs">{cells}</span>'


def source(kind, detail=''):
    label = {'code': 'code', 'product': 'product', 'screens': 'screens'}[kind]
    return f'<span class="sy-chip">{label}{(" · " + detail) if detail else ""}</span>'


# ---------------------------------------------------------------- data
JOBS = [
    # id, name, sub, source, src detail, schedule words, cron, next, last status, last duration, strip, row tone
    ('contacts_export', 'contacts_export', 'fluxx workflow · contacts_export', 'screens', 'fluxx', 'every hour at :00', '0 * * * *', '15:00', 'missed', '—', 'ooooooooooooooooooow', 'warn'),
    ('app-import-prices', 'app:import-prices', 'command · --source=erp', 'code', '', 'every day at 06:00', '0 6 * * *', 'tomorrow 06:00', 'failed', '4 min 12', 'oooooooooooooooooobb', 'bad'),
    ('catalog_sync_2min', 'catalog_sync_2min', 'fluxx workflow · catalog_sync', 'screens', 'fluxx', 'every 2 minutes', 'PT2M', '14:08', 'running', '38 s', 'ooooooooooooooooooor', ''),
    ('fluxx-self-heal', 'fluxx · self-heal', 'fluxx:runtime:self-heal', 'product', 'fluxx', 'every 5 minutes', '*/5 * * * *', '14:10', 'succeeded', '0.4 s', 'oooooooooooooooooooo', ''),
    ('app-send-reminders', 'app:send-reminders', 'service · ReminderSender::send', 'code', '', 'every 15 minutes, 08:00–20:00', '*/15 8-19 * * *', '14:15', 'skipped_overlap', '—', 'ooooooooooooooioooio', ''),
    ('fluxx-prune', 'fluxx · prune runs and payloads', 'fluxx:prune:runs · fluxx:prune:payloads', 'product', 'fluxx', 'every day at 03:00', '0 3 * * *', 'tomorrow 03:00', 'succeeded', '12 s', 'oooooooooooooooooooo', ''),
    ('fluxx-daily-recap', 'fluxx · daily recap', 'fluxx:workflow:daily-recap', 'product', 'fluxx', 'every day at 07:30', '30 7 * * *', 'tomorrow 07:30', 'succeeded', '2 s', 'oooooooooooooooooooo', ''),
    ('app-sitemap', 'app:sitemap:generate', 'command', 'code', '', 'every Monday at 02:00', '0 2 * * 1', 'Mon 2026-11-30 02:00', 'succeeded', '1 min 40', '..............oooooo', ''),
    ('tollbooth-maintain', 'tollbooth · monitoring maintenance', 'tollbooth:monitoring:maintain', 'product', 'tollbooth', 'every minute', '* * * * *', '—', 'paused', '0.2 s', 'ooooooooooooooofffff', 'off'),
]


def jobs_screen():
    rows = []
    for (jid, name, sub, src, srcd, words, cron, nxt, last, dur, strip_code, tone) in JOBS:
        cls = {'bad': ' bad', 'warn': ' warn'}.get(tone, '')
        name_html = f'<span class="strong{" sy-mu" if tone == "off" else ""}">{name}</span>'
        rows.append(f'''<a class="sy-tr{cls}" role="row" href="#job"><span role="cell" class="cell-stack"><span class="sy-cell-label">Job</span>{name_html}<small>{sub}</small></span>
<span role="cell"><span class="sy-cell-label">Source</span>{source(src, srcd)}</span>
<span role="cell" class="cell-stack"><span class="sy-cell-label">Schedule</span><span>{words}</span><small>{cron}</small></span>
<span role="cell"><span class="sy-cell-label">Next run</span>{nxt}</span>
<span role="cell" class="cell-stack"><span class="sy-cell-label">Last run</span>{badge(last)}<small>{dur}</small></span>
<span role="cell"><span class="sy-cell-label">Last 20</span>{strip(strip_code)}</span></a>''')
    return f'''{top([('headway', '#jobs'), ('jobs', '#jobs')], 'Filter by name, command or target')}
<div class="sy-head">
<div><h1>Jobs</h1><div class="sub">9 jobs · 3 from the code · 4 from products · 2 from the screens · 1 paused</div></div>
<div class="sy-actions"><a class="sy-btn pri" href="#new">{ic('play')}Schedule a target</a></div>
</div>
<div class="sy-stats">
<div class="sy-stat"><div class="sy-th">Runs · 24h</div><div class="v">1 214</div></div>
<div class="sy-stat"><div class="sy-th">Failed · 24h</div><div class="v" style="color:var(--sy-bad)">2</div></div>
<div class="sy-stat"><div class="sy-th">Missed · 24h</div><div class="v" style="color:var(--sy-bad)">1</div></div>
<div class="sy-stat"><div class="sy-th">Next run</div><div class="v">14:08 <small>catalog_sync_2min</small></div></div>
</div>
<div class="sy-filters">
<button class="sy-flt on" type="button">source <b>all</b> {ic('chevron')}</button>
<button class="sy-flt" type="button">product {ic('chevron')}</button>
<button class="sy-flt" type="button">last status {ic('chevron')}</button>
<button class="sy-flt" type="button">paused {ic('chevron')}</button>
</div>
<section class="sy-panel">
<div class="sy-table-wrap">
<div class="sy-table" role="table" style="--cols:minmax(230px,1.6fr) 170px minmax(190px,1.2fr) 140px 150px 170px;--min:1060px">
<div class="sy-tr head" role="row"><span role="columnheader"><a class="sy-sort on" href="#jobs">Job · attention first ↓</a></span><span role="columnheader">Source</span><span role="columnheader">Schedule</span><span role="columnheader"><a class="sy-sort" href="#jobs">Next run</a></span><span role="columnheader">Last run</span><span role="columnheader">Last 20 runs</span></div>
{''.join(rows)}
</div>
</div>
<div class="sy-foot"><span>9 jobs · failing and missed first, then by next run</span><span class="hw-legend">{strip('o')} succeeded {strip('b')} failed {strip('w')} missed {strip('i')} skipped {strip('f')} paused</span></div>
</section>'''


def job_screen():
    history = [
        ('14:00', 'scheduled', 'failed', '4 min 12', 'Erp\\TimeoutException · the ERP did not answer within 240 s', 'manual · ops@demo.test'),
        ('2026-11-28 06:00', 'schedule', 'failed', '4 min 00', 'Erp\\TimeoutException · the ERP did not answer within 240 s', 'schedule'),
        ('2026-11-27 06:00', 'schedule', 'succeeded', '3 min 48', 'imported 18 204 prices', 'schedule'),
        ('2026-11-26 06:00', 'schedule', 'succeeded', '3 min 51', 'imported 18 199 prices', 'schedule'),
        ('2026-11-25 06:03', 'schedule', 'succeeded', '3 min 40', 'imported 18 150 prices · caught up after a restart', 'catch_up'),
    ]
    rows = []
    for when, _, st, dur, what, trig in history:
        cls = ' bad' if st == 'failed' else ''
        rows.append(f'''<a class="sy-tr{cls}" role="row" href="#execution"><span role="cell"><span class="sy-cell-label">Scheduled</span>{when}</span>
<span role="cell"><span class="sy-cell-label">Status</span>{badge(st)}</span>
<span role="cell" class="r"><span class="sy-cell-label">Duration</span>{dur}</span>
<span role="cell"><span class="sy-cell-label">Outcome</span><span style="white-space:normal">{what}</span></span>
<span role="cell"><span class="sy-cell-label">Trigger</span>{trig}</span></a>''')
    nxt = ['Sun 2026-11-29 06:00', 'Mon 2026-11-30 06:00', 'Tue 2026-12-01 06:00', 'Wed 2026-12-02 06:00', 'Thu 2026-12-03 06:00',
           'Fri 2026-12-04 06:00', 'Sat 2026-12-05 06:00', 'Sun 2026-12-06 06:00', 'Mon 2026-12-07 06:00', 'Tue 2026-12-08 06:00']
    nxt_html = ''.join(f'<span>{i + 1}</span><span>{d}</span>' for i, d in enumerate(nxt))
    return f'''{top([('headway', '#jobs'), ('jobs', '#jobs'), ('app:import-prices', '#job')])}
<div class="sy-head">
<div><h1>app:import-prices {badge('failed').replace('sy-badge bad', 'sy-badge bad solid')}</h1><div class="sub">command · from the code (App\\Command\\ImportPricesCommand, #[AsCronTask]) · schedule <b>default</b></div></div>
<div class="sy-actions">
<button class="sy-btn" type="button">{ic('play')}Run now</button>
<button class="sy-btn" type="button">{ic('pause')}Pause</button>
</div>
</div>
<div class="sy-notice bad"><span class="sy-dot bad"></span><div><b>Failed twice in a row.</b> Last error at 14:04: <span class="sy-m">Erp\\TimeoutException</span>, the ERP did not answer within 240 s. <a href="#execution">see the execution →</a></div></div>
<div class="mk-cols even">
<section class="sy-panel">
<div class="sy-ph"><h2>Definition <small>read-only: changed in the code</small></h2></div>
<div class="sy-kv" style="padding:16px 20px">
<span>Schedule</span><span>every day at 06:00 <span class="sy-mu">· 0 6 * * *</span></span>
<span>Timezone</span><span>Europe/Paris <span class="sy-mu">· host default</span></span>
<span>Runs</span><span>app:import-prices --source=erp</span>
<span>Job id</span><span>command:app:import-prices --source=erp</span>
<span>Overlap</span><span>skip <span class="sy-mu">· default</span></span>
<span>Missed runs</span><span>run once <span class="sy-mu">· default</span></span>
<span>Max duration</span><span>10 min</span>
<span>Jitter</span><span>none</span>
<span>Transport</span><span>headway_jobs</span>
</div>
<div class="sy-foot"><span>policies come from the code's #[AsCronTask] or Headway's defaults</span></div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Next 10 runs <small>Europe/Paris</small></h2></div>
<div class="sy-kv hw-next" style="padding:14px 20px">{nxt_html}</div>
</section>
</div>
<section class="sy-panel">
<div class="sy-ph"><h2>History <small>30 days · 31 runs · 2 failed</small></h2><div class="sy-segs inset" role="group" aria-label="Status"><a class="sy-seg sel" href="#job">all</a><a class="sy-seg" href="#job">failed</a><a class="sy-seg" href="#job">missed</a></div></div>
<div class="hw-durations" role="img" aria-label="Duration of the last 30 runs">{''.join(f'<i class="{c}" style="height:{h}%"></i>' for c, h in [('ok', 62), ('ok', 60), ('ok', 61), ('ok', 63), ('ok', 58), ('ok', 60), ('ok', 61), ('ok', 64), ('ok', 60), ('ok', 59), ('ok', 61), ('ok', 60), ('ok', 63), ('ok', 62), ('ok', 60), ('ok', 61), ('ok', 58), ('ok', 60), ('ok', 61), ('ok', 63), ('ok', 60), ('ok', 62), ('ok', 61), ('ok', 60), ('ok', 59), ('ok', 61), ('ok', 63), ('ok', 64), ('bad', 66), ('bad', 70)])}<b class="hw-limit" style="bottom:100%"></b></div>
<div class="sy-table-wrap">
<div class="sy-table" role="table" style="--cols:170px 130px 100px minmax(320px,1fr) 190px;--min:900px">
<div class="sy-tr head" role="row"><span role="columnheader">Scheduled</span><span role="columnheader">Status</span><span role="columnheader" class="r">Duration</span><span role="columnheader">Outcome</span><span role="columnheader">Trigger</span></div>
{''.join(rows)}
</div>
</div>
<div class="sy-foot"><span>bars: duration, max 10 min at the top</span><a href="#executions">every execution →</a></div>
</section>'''


def job_screen_target():
    rows = []
    for when, st, dur, run in [('14:06', 'running', '38 s', 'fluxx run 01JDZ4K7 · running'), ('14:04', 'succeeded', '41 s', 'fluxx run 01JDZ4F2 · completed with warnings'),
                               ('14:02', 'succeeded', '39 s', 'fluxx run 01JDZ49X · completed'), ('14:00', 'skipped_overlap', '—', 'the 13:58 run was still going'),
                               ('13:58', 'succeeded', '2 min 03', 'fluxx run 01JDZ3ZQ · completed')]:
        rows.append(f'''<a class="sy-tr" role="row" href="#execution"><span role="cell"><span class="sy-cell-label">Scheduled</span>{when}</span>
<span role="cell"><span class="sy-cell-label">Status</span>{badge(st)}</span>
<span role="cell" class="r"><span class="sy-cell-label">Duration</span>{dur}</span>
<span role="cell"><span class="sy-cell-label">Started</span>{('<span style="color:var(--sy-accent)">' + MARK_FLUXX.format(s=14) + ' ' + run + '</span>') if run.startswith('fluxx') else '<span class="sy-mu">' + run + '</span>'}</span></a>''')
    return f'''{top([('headway', '#jobs'), ('jobs', '#jobs'), ('catalog_sync_2min', '#job-target')])}
<div class="sy-head">
<div><h1>catalog_sync_2min <span class="sy-badge running solid">RUNNING</span></h1><div class="sub">fluxx workflow catalog_sync · created from the screens by admin@demo.test on 2026-11-20</div></div>
<div class="sy-actions">
<button class="sy-btn" type="button">{ic('play')}Run now</button>
<button class="sy-btn" type="button">{ic('pause')}Pause</button>
<a class="sy-btn" href="#new">{ic('sliders')}Edit</a>
</div>
</div>
<div class="mk-cols">
<section class="sy-panel">
<div class="sy-ph"><h2>Definition</h2></div>
<div class="sy-kv" style="padding:16px 20px">
<span>Target</span><span>{MARK_FLUXX.format(s=14)} fluxx · workflow catalog_sync</span>
<span>Parameters</span><span>channel = shopify · full = no</span>
<span>Schedule</span><span>every 2 minutes <span class="sy-mu">· PT2M</span></span>
<span>Timezone</span><span>Europe/Paris</span>
<span>Overlap</span><span>skip</span>
<span>Missed runs</span><span>skip</span>
<span>Max duration</span><span>5 min</span>
<span>Environments</span><span>prod</span>
</div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>History <small>the runs it started in fluxx</small></h2></div>
<div class="sy-table-wrap">
<div class="sy-table" role="table" style="--cols:110px 160px 90px minmax(260px,1fr);--min:640px">
<div class="sy-tr head" role="row"><span role="columnheader">Scheduled</span><span role="columnheader">Status</span><span role="columnheader" class="r">Duration</span><span role="columnheader">Started</span></div>
{''.join(rows)}
</div>
</div>
<div class="sy-foot"><span>a job on a fluxx workflow ends when its run ends; a failed run fails the execution</span></div>
</section>
</div>'''


EXECS = [
    ('14:06:00', 'catalog_sync_2min', 'running', '14:06:01', '38 s…', 'schedule', 'fluxx run 01JDZ4K7', ''),
    ('14:05:00', 'fluxx · self-heal', 'succeeded', '14:05:01', '0.4 s', 'schedule', '', ''),
    ('14:04:00', 'catalog_sync_2min', 'succeeded', '14:04:01', '41 s', 'schedule', 'fluxx run 01JDZ4F2', ''),
    ('14:00:00', 'app:import-prices', 'failed', '14:00:09', '4 min 12', 'manual · ops@demo.test', '', 'bad'),
    ('14:00:00', 'contacts_export', 'missed', '—', '—', 'schedule', 'no consumer on headway_jobs for 3 min', 'warn'),
    ('14:00:00', 'app:send-reminders', 'skipped_overlap', '—', '—', 'schedule', 'the 13:45 run was still going', ''),
    ('13:45:00', 'app:send-reminders', 'too_long', '13:45:01', '17 min…', 'schedule', 'past its 10 min maximum', ''),
    ('03:00:00', 'fluxx · prune runs and payloads', 'succeeded', '03:00:01', '12 s', 'schedule', '', ''),
]


def executions_screen():
    rows = []
    for sched, job, st, start, dur, trig, note, tone in EXECS:
        cls = {'bad': ' bad', 'warn': ' warn'}.get(tone, '')
        rows.append(f'''<a class="sy-tr{cls}" role="row" href="#execution"><span role="cell"><span class="sy-cell-label">Scheduled</span>{sched}</span>
<span role="cell" class="cell-stack"><span class="sy-cell-label">Job</span><span class="strong">{job}</span></span>
<span role="cell"><span class="sy-cell-label">Status</span>{badge(st)}</span>
<span role="cell"><span class="sy-cell-label">Started</span>{start}</span>
<span role="cell" class="r"><span class="sy-cell-label">Duration</span>{dur}</span>
<span role="cell"><span class="sy-cell-label">Trigger</span>{trig}</span>
<span role="cell"><span class="sy-cell-label">Note</span><span class="sy-mu" style="white-space:normal">{note}</span></span></a>''')
    return f'''{top([('headway', '#jobs'), ('executions', '#executions')], 'Filter by job')}
<div class="sy-head">
<div><h1>Executions</h1><div class="sub">today · 1 214 executions · 2 failed · 1 missed · 1 too long</div></div>
<div class="sy-actions"><span class="sy-live"><span class="sy-dot running pulse"></span><b>Live</b> · 3 s ago</span><button class="sy-btn sm" type="button">{ic('pause')}Pause</button></div>
</div>
<div class="sy-filters">
<button class="sy-flt on" type="button">period <b>today</b> {ic('chevron')}</button>
<button class="sy-flt" type="button">status {ic('chevron')}</button>
<button class="sy-flt" type="button">job {ic('chevron')}</button>
<button class="sy-flt" type="button">trigger {ic('chevron')}</button>
<label class="sy-switch" style="margin-left:auto;font:12px var(--sy-mono);color:var(--sy-muted)"><input type="checkbox" checked> hide succeeded runs of jobs every 5 min or more often</label>
</div>
<section class="sy-panel">
<div class="sy-table-wrap">
<div class="sy-table" role="table" style="--cols:120px minmax(190px,1.2fr) 160px 90px 90px 170px minmax(200px,1fr);--min:1060px">
<div class="sy-tr head" role="row"><span role="columnheader"><a class="sy-sort on" href="#executions">Scheduled ↓</a></span><span role="columnheader">Job</span><span role="columnheader">Status</span><span role="columnheader">Started</span><span role="columnheader" class="r">Duration</span><span role="columnheader">Trigger</span><span role="columnheader">Note</span></div>
{''.join(rows)}
</div>
</div>
<div class="sy-foot"><span>8 of 1 214 shown · 1 206 hidden by the frequent-jobs switch</span><span>50 per page</span></div>
</section>'''


def execution_screen():
    out = '''[2026-11-28 14:00:09] Importing prices from erp…
[2026-11-28 14:00:11] Fetched page 1/12 (1 500 prices)
[2026-11-28 14:00:24] Fetched page 2/12 (1 500 prices)
<span class="dim">… 38 lines …</span>
[2026-11-28 14:04:20] Fetching page 9/12
<span class="bad">[2026-11-28 14:04:21] ERROR The ERP did not answer within 240 s</span>'''
    return f'''{top([('headway', '#jobs'), ('executions', '#executions'), ('01JDZ3V8', '#execution')])}
<div class="sy-head">
<div><h1>app:import-prices <span class="sy-badge bad solid">FAILED</span></h1><div class="sub">execution 01JDZ3V8 · run now by ops@demo.test · worker web-2 (pid 4121)</div></div>
<div class="sy-actions"><button class="sy-btn" type="button">{ic('relaunch')}Run again</button><a class="sy-btn" href="#job">open the job</a></div>
</div>
<div class="sy-stats">
<div class="sy-stat"><div class="sy-th">Scheduled</div><div class="v">14:00:00</div></div>
<div class="sy-stat"><div class="sy-th">Started</div><div class="v">14:00:09 <small>+9 s</small></div></div>
<div class="sy-stat"><div class="sy-th">Duration</div><div class="v">4 min 12</div></div>
<div class="sy-stat"><div class="sy-th">Exit code</div><div class="v" style="color:var(--sy-bad)">1</div></div>
</div>
<div class="mk-cols">
<section class="sy-panel">
<div class="sy-ph"><h2>Error</h2></div>
<div class="sy-kv" style="padding:16px 20px">
<span>Class</span><span>App\\Erp\\TimeoutException</span>
<span>Message</span><span>The ERP did not answer within 240 s</span>
<span>Where</span><span>src/Erp/Client.php:88</span>
<span>Trigger</span><span>manual · ops@demo.test</span>
<span>Parameters</span><span class="sy-mu">none</span>
<span>Started</span><span class="sy-mu">nothing in another product</span>
</div>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Output <small>last 50 lines of 92</small></h2><button class="sy-btn sm ghost" type="button">{ic('copy')}Copy</button></div>
<pre class="sy-code">{out}</pre>
</section>
</div>'''


def hour_ticks():
    return ''.join(f'<span style="left:{h / 24 * 100:.3f}%">{h:02d}</span>' for h in range(0, 24, 3))


def pct(hh, mm=0):
    return (hh * 60 + mm) / 1440 * 100


def today_screen():
    now = pct(14, 6)
    lanes = []

    def lane(name, sub, content, cls=''):
        lanes.append(f'<div class="hw-lane{cls}"><div class="hw-lane-name"><b>{name}</b><small>{sub}</small></div><div class="hw-track">{content}<b class="hw-now" style="left:{now:.3f}%"></b></div></div>')

    def run(h, m, minutes, tone, title):
        return f'<i class="hw-run {tone}" style="left:{pct(h, m):.3f}%;width:max(3px,{minutes / 1440 * 100:.3f}%)" title="{title}"></i>'

    def mark(h, m, title):
        return f'<i class="hw-mark" style="left:{pct(h, m):.3f}%" title="{title}"></i>'

    lane('app:import-prices', 'daily 06:00', run(6, 0, 4, 'bad', '06:00 failed · 4 min') + run(14, 0, 4.2, 'bad', '14:00 run now · failed'), ' bad')
    lane('contacts_export', 'hourly', ''.join(run(h, 0, 6, 'ok', f'{h:02d}:00 succeeded') for h in range(0, 14)) + '<i class="hw-run warning missed" style="left:%.3f%%" title="14:00 missed"></i>' % pct(14) + ''.join(mark(h, 0, f'{h:02d}:00') for h in range(15, 24)))
    lane('catalog_sync_2min', 'every 2 min · 422 runs', f'<i class="hw-band ok" style="left:0;width:{now:.3f}%"></i>' + '<i class="hw-run info" style="left:%.3f%%" title="14:00 skipped"></i>' % pct(14) + f'<i class="hw-band future" style="left:{now:.3f}%;width:{100 - now:.3f}%"></i>')
    lane('fluxx · self-heal', 'every 5 min · 169 runs', f'<i class="hw-band ok" style="left:0;width:{now:.3f}%"></i><i class="hw-band future" style="left:{now:.3f}%;width:{100 - now:.3f}%"></i>')
    lane('app:send-reminders', '08:00–20:00 every 15 min', ''.join(run(h, m, 3, 'ok', f'{h:02d}:{m:02d}') for h in range(8, 14) for m in (0, 15, 30, 45) if not (h == 13 and m == 45)) + run(13, 45, 21, 'warning', '13:45 too long, still running') + run(14, 0, 1, 'info', '14:00 skipped') + ''.join(mark(h, m, f'{h:02d}:{m:02d}') for h in range(14, 20) for m in (0, 15, 30, 45) if (h, m) > (14, 6)))
    lane('fluxx · prune runs and payloads', 'daily 03:00', run(3, 0, 1, 'ok', '03:00 succeeded · 12 s'))
    lane('fluxx · daily recap', 'daily 07:30', run(7, 30, 1, 'ok', '07:30 succeeded'))
    lane('tollbooth · monitoring maintenance', 'paused since 11:40', f'<i class="hw-band ok" style="left:0;width:{pct(11, 40):.3f}%"></i><i class="hw-band off" style="left:{pct(11, 40):.3f}%;width:{100 - pct(11, 40):.3f}%"></i>', ' off')

    return f'''{top([('headway', '#jobs'), ('today', '#today')])}
<div class="sy-head">
<div><h1>Today</h1><div class="sub">Saturday 2026-11-28 · Europe/Paris · now 14:06</div></div>
<div class="sy-actions"><div class="sy-segs" role="group" aria-label="Day"><a class="sy-seg" href="#today">yesterday</a><a class="sy-seg sel" href="#today">today</a><a class="sy-seg" href="#today">tomorrow</a></div></div>
</div>
<section class="sy-panel">
<div class="sy-ph"><h2>Timeline <small>past runs as bars, next runs as marks</small></h2><div class="sy-legend"><span><i class="ok"></i>succeeded</span><span><i class="bad"></i>failed</span><span><i class="warning"></i>missed · too long</span><span><i class="info"></i>skipped</span><span><i class="off"></i>paused</span></div></div>
<div class="hw-timeline">
<div class="hw-lane hw-axis"><div class="hw-lane-name"></div><div class="hw-track">{hour_ticks()}<b class="hw-now" style="left:{now:.3f}%"><em>14:06</em></b></div></div>
{''.join(lanes)}
</div>
<div class="sy-foot"><span>jobs that run every 5 min or more often are drawn as a band; their failures still show as bars</span><span>busiest: 14:00 · 5 runs due in the same minute</span></div>
</section>'''


def new_screen():
    return f'''{top([('headway', '#jobs'), ('jobs', '#jobs'), ('schedule a target', '#new')])}
<div class="sy-head">
<div><h1>Schedule a target</h1><div class="sub">only what a product or the application exposes can be scheduled · no command line</div></div>
</div>
<div class="mk-cols">
<section class="sy-panel sy-form-panel">
<div class="sy-ph"><h2>Job</h2></div>
<form class="sy-form" style="padding:18px 20px">
<div class="sy-field"><label>Target</label><select><option>fluxx · workflow · catalog_sync</option><option>fluxx · workflow · contacts_export</option><option>app · command · app:reindex (marked schedulable)</option></select><small>targets you may start: fluxx workflows, and the commands the application marks #[AsSchedulableCommand]</small></div>
<div class="sy-field"><label>Name</label><input value="catalog_sync_2min"></div>
<div class="sy-field"><label>Parameters</label><div class="sy-kv"><span>channel</span><span><select><option>shopify</option><option>amazon</option></select></span><span>full</span><span><label class="sy-switch"><input type="checkbox"> full sync</label></span></div></div>
<div class="sy-field"><label>Schedule</label><div class="sy-segs" role="group"><button class="sy-seg" type="button">cron</button><button class="sy-seg" type="button" aria-pressed="true">every</button></div><input value="2 minutes"><small>every 2 minutes · next: 14:08, 14:10, 14:12…</small></div>
<div class="sy-field"><label>Overlap</label><div class="sy-segs" role="group"><button class="sy-seg" type="button" aria-pressed="true">skip</button><button class="sy-seg" type="button">wait</button><button class="sy-seg" type="button">allow</button></div><small>skip: no new run while the previous one is still going; recorded as skipped</small></div>
<div class="sy-field"><label>Missed runs</label><div class="sy-segs" role="group"><button class="sy-seg" type="button" aria-pressed="true">skip</button><button class="sy-seg" type="button">run once</button><button class="sy-seg" type="button">run all</button></div><small>when the scheduler worker was down</small></div>
<div class="sy-field"><label>Max duration</label><input value="5 min"></div>
<div class="sy-field"><label>Timezone</label><input value="Europe/Paris"></div>
<div class="sy-form-actions"><button class="sy-btn pri" type="button">Create the job</button><a class="sy-btn ghost" href="#jobs">Cancel</a></div>
</form>
</section>
<section class="sy-panel">
<div class="sy-ph"><h2>Next 10 runs <small>preview</small></h2></div>
<div class="sy-kv hw-next" style="padding:14px 20px">{''.join(f'<span>{i + 1}</span><span>14:{8 + 2 * i:02d}</span>' for i in range(10))}</div>
<div class="sy-foot"><span>a workflow started by headway shows "started by catalog_sync_2min" in fluxx</span></div>
</section>
</div>'''


def health_screen():
    checks = [
        ('ok', 'scheduler worker', 'Ticking: last heartbeat 4 s ago on web-1 (schedules default, headway)'),
        ('warning', 'missed runs', '1 run missed in the last 24 h: contacts_export at 14:00'),
        ('warning', 'failed runs', '2 runs failed in the last 24 h: app:import-prices'),
        ('ok', 'job transport', 'headway_jobs is consumed: 2 workers, 0 messages waiting'),
        ('ok', 'schedule state', 'Shared: cache pool cache.app (Redis)'),
        ('ok', 'lock', 'Shared: lock store redis'),
        ('info', 'paused job', 'tollbooth · monitoring maintenance paused since 11:40 by admin@demo.test'),
    ]
    rows = ''.join(f'<div class="sy-check-row{(" " + t) if t in ("bad", "warning") else ""}"><span class="sy-dot {t}"></span><span class="n">{n}</span><span>{d}</span><a class="t" href="#jobs">details →</a></div>' for t, n, d in checks)
    return f'''{top([('headway', '#jobs'), ('health', '#health')])}
<div class="sy-head">
<div><h1>Health</h1><div class="sub">7 checks · 2 warnings · part of the suite health page</div></div>
<div class="sy-actions"><a class="sy-btn" href="#health">suite health →</a></div>
</div>
<section class="sy-panel">
<div class="sy-checks">{rows}</div>
</section>'''


CSS = '''
body{margin:0;background:#101113;color:#e8e6e1}
.mk-top{position:sticky;top:0;z-index:50;display:flex;flex-wrap:wrap;gap:12px 24px;align-items:center;padding:12px 32px;background:#16181a;border-bottom:1px solid #33363a}
.mk-top h1{margin:0;font:600 15px Inter,sans-serif}
.mk-top nav{display:flex;flex-wrap:wrap;gap:4px 14px;font:12px 'JetBrains Mono',monospace}
.mk-top nav a{color:#c9c5bc;text-decoration:none}
.mk-top nav a:hover{color:#fff}
.mk-theme{margin-left:auto;display:flex;border:1px solid #44474b}
.mk-theme button{height:28px;padding:0 12px;background:none;border:0;color:#a6a29a;font:12px 'JetBrains Mono',monospace;cursor:pointer}
.mk-theme button[aria-pressed=true]{background:#33363a;color:#fff}
.mk-sec{padding:40px 32px 8px;max-width:1440px;margin:0 auto}
.mk-sec h2{margin:0 0 6px;font:600 20px Inter,sans-serif}
.mk-sec p{margin:0;max-width:980px;font:14px/1.55 Inter,sans-serif;color:#b9b5ad}
.mk-sec p code,.mk-end code{font:12px 'JetBrains Mono',monospace;color:#e8e6e1}
.mk-frame{max-width:1440px;margin:16px auto 0;border:1px solid #3a3d41;box-shadow:0 20px 60px rgba(0,0,0,.4);overflow:hidden;background:var(--sy-bg);color:var(--sy-text);font-family:var(--sy-sans)}
.mk-frame .sy-app{min-height:0}
.mk-ask{margin:16px 0 0;padding:14px 18px;border:1px dashed #5b5f64;font:13px/1.6 Inter,sans-serif;color:#d6d2ca;max-width:980px}
.mk-ask b{color:#fff}
.mk-ask ol{margin:6px 0 0;padding-left:20px}
.mk-end{padding:48px 32px 80px;max-width:1440px;margin:0 auto;font:14px/1.7 Inter,sans-serif;color:#d6d2ca}
.mk-end h2{margin:0 0 10px;font:600 20px Inter,sans-serif;color:#fff}
.mk-end table{border-collapse:collapse;font:12px 'JetBrains Mono',monospace}
.mk-end td,.mk-end th{border:1px solid #3a3d41;padding:6px 10px;text-align:left}
.mk-pill{display:inline-block;margin-left:8px;font:500 11px 'JetBrains Mono',monospace;color:#a6a29a;border:1px solid #44474b;padding:1px 6px;vertical-align:2px}
.mk-new{display:inline-block;font:600 10px 'JetBrains Mono',monospace;color:#1b1406;background:#f0b429;padding:1px 5px;margin-left:6px;vertical-align:2px}
.mk-mark{flex:none;vertical-align:middle}
.mk-cols{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.5fr);gap:24px;align-items:start}
.mk-cols>div>.sy-panel{margin-bottom:24px}
.mk-cols.even{grid-template-columns:minmax(0,1fr) minmax(0,1fr);margin-bottom:24px}
.mk-cols .sy-panel{margin-bottom:0}

/* Proposed for switchyard-ui (not in the catalogue yet) */
.mk-frame .sy-chip{white-space:nowrap}
.hw-strip{display:inline-flex;gap:2px;align-items:center}
.hw-strip i{width:5px;height:14px;background:var(--tone,var(--sy-line-strong))}
.hw-strip i.empty{background:var(--sy-line-soft)}
.hw-strip i.off{background:var(--sy-off-line)}
.hw-legend{display:inline-flex;gap:10px;align-items:center}
.hw-legend .hw-strip i{height:10px}
.sy-tr.warn>*{background:var(--sy-row-warn)}
.hw-next{grid-template-columns:28px minmax(0,1fr)}
.hw-durations{position:relative;display:flex;align-items:flex-end;gap:2px;height:56px;padding:12px 20px 0;border-bottom:1px solid var(--sy-line)}
.hw-durations i{flex:1;background:var(--tone);opacity:.75}
.hw-durations i.ok{background:var(--sy-sel);opacity:1}
.hw-timeline{padding:8px 0 4px}
.hw-lane{display:grid;grid-template-columns:240px minmax(0,1fr);align-items:center;min-height:34px;border-bottom:1px solid var(--sy-line-soft)}
.hw-lane.bad{background:var(--sy-row-bad)}
.hw-lane.off .hw-lane-name b{color:var(--sy-muted)}
.hw-lane-name{padding:6px 14px 6px 20px;display:flex;flex-direction:column;gap:1px;min-width:0}
.hw-lane-name b{font:600 12.5px var(--sy-sans);color:var(--sy-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hw-lane-name small{font:11px var(--sy-mono);color:var(--sy-faint)}
.hw-track{position:relative;height:34px;margin-right:20px;background:repeating-linear-gradient(90deg,transparent 0 calc(12.5% - 1px),var(--sy-line-soft) calc(12.5% - 1px) 12.5%)}
.hw-run{position:absolute;top:10px;height:14px;background:var(--tone)}
.hw-run.missed{width:3px;top:6px;height:22px;background:repeating-linear-gradient(180deg,var(--tone) 0 3px,transparent 3px 5px)}
.hw-band{position:absolute;top:15px;height:4px;background:var(--tone)}
.hw-band.ok{background:var(--sy-tint-ok);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--sy-ok) 40%,transparent)}
.hw-band.future{background:repeating-linear-gradient(90deg,var(--sy-edge) 0 1px,transparent 1px 4px);opacity:.6}
.hw-band.off{background:repeating-linear-gradient(135deg,var(--sy-off-line) 0 3px,transparent 3px 6px);height:8px;top:13px}
.hw-mark{position:absolute;top:12px;width:1px;height:10px;background:var(--sy-edge)}
.hw-now{position:absolute;top:0;bottom:0;width:1px;background:var(--sy-accent)}
.hw-now em{position:absolute;top:5px;right:4px;font:600 10px var(--sy-mono);color:var(--sy-accent);font-style:normal}
.hw-axis{min-height:24px}
.hw-axis .hw-track{height:24px;background:none}
.hw-axis .hw-track>span{position:absolute;top:6px;font:10px var(--sy-mono);color:var(--sy-faint);transform:translateX(-50%)}
.hw-axis .hw-track>span:first-child{transform:none}
'''


def page():
    screens = [
        ('jobs', '1 · Jobs', '/switchyard/headway/jobs', 'Every job, whatever its source, worst first: failed and missed jobs on top, then by next run. One row per job: what it runs, where it comes from, its schedule in words with the expression below, the next run, the last run and a strip of the last 20 runs <span class="mk-new">NEW COMPONENT</span>.', jobs_screen(),
         ['Sorting: attention first then next run (proposed), or next run only?', 'Show the cron expression under the words (proposed), or only on the job page?', 'The run strip: 20 runs (proposed) or a time window (last 24 h)? It is a new component for switchyard-ui.']),
        ('job', '2 · Job from the code', '/switchyard/headway/jobs/{id}', 'A host job (#[AsCronTask]): its definition is read-only, since it lives in the code; an operator can still run it now or pause it. The duration bars show drift before a job reaches its maximum.', job_screen(),
         ['Run now: no confirmation (proposed, it is what the schedule would do anyway), or the confirm level?', 'Show the internal job id (command:… / service:…) on the page, or keep it for the CLI only?']),
        ('job-target', '3 · Job from the screens', '/switchyard/headway/jobs/{id}', 'A job created on a fluxx workflow: editable, with parameters; its history lists the fluxx runs it started, with links both ways.', job_screen_target(),
         ['Does an execution on a fluxx workflow last as long as the run (proposed), or end once the run is started?']),
        ('new', '4 · Schedule a target', '/switchyard/headway/jobs/new', 'Creating a job: pick a target among those exposed by the products and the application, set its parameters, a schedule (cron or interval) with the next runs as a preview, and the policies. Suite admin only (no product admin role, suite.md 5.4).', new_screen(),
         ['Cron and interval both (proposed), or cron only?', 'Who can create jobs: suite admin only (follows 5.4), or Headway operators too?']),
        ('executions', '5 · Executions', '/switchyard/headway/executions', 'Every execution across jobs, newest first, with live refresh. A switch hides the successful runs of frequent jobs, which would otherwise bury everything else (a 2-minute job makes 720 rows a day).', executions_screen(),
         ['The frequent-jobs switch: on by default (proposed)? Threshold every 5 min or more often?']),
        ('execution', '6 · Execution', '/switchyard/headway/executions/{id}', 'One execution: timing (scheduled vs started, to see lag), the error and the last lines of output.', execution_screen(),
         ['Output: the last 50 lines (proposed, headway.md 14), or the full output stored with its own retention?']),
        ('today', '7 · Today', '/switchyard/headway/today', 'The day as a timeline <span class="mk-new">NEW COMPONENT</span>: one lane per job, past runs as bars in their status tone, next runs as marks, a line for now. Frequent jobs become a band so the page stays readable. Meant to answer "what runs at night, and what overlaps".', today_screen(),
         ['Yesterday / today / tomorrow (proposed), or a free date and a 7-day view?', 'Fluxx has a run timeline to promote to the kit (suite.md 2.3): build this one as that shared component, or Headway\'s own first?']),
        ('health', '8 · Health', '/switchyard/headway/health', 'Headway\'s checks (headway.md 9 and 3.1), also gathered on the suite health page.', health_screen(), []),
    ]
    nav = ''.join(f'<a href="#{a}">{t}</a>' for a, t, *_ in screens) + '<a href="#decisions">Decisions</a>'
    body = []
    for anchor, title, path, intro, content, questions in screens:
        body.append(section(anchor, title, path, intro))
        body.append(frame(anchor if anchor in [n[0] for n in NAV] else ('jobs' if anchor in ('job', 'job-target', 'new') else 'executions'), content))
        if questions:
            body.append(ask(questions))
    tones = ''.join(f'<tr><td>{s}</td><td>{TONES[s][0]}</td><td>{badge(s)}</td></tr>' for s in TONES)
    return f'''<!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Headway screens · mockup</title>
<link rel="stylesheet" href="{CSS_HREF}">
<style>{CSS}</style>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" style="position:absolute" aria-hidden="true">
{symbols}
</svg>
<header class="mk-top">
<h1>Headway · screens mockup</h1>
<nav aria-label="Screens">{nav}</nav>
<div class="mk-theme" role="group" aria-label="Theme of the screens"><button type="button" data-mk-theme="dark" aria-pressed="true">dark</button><button type="button" data-mk-theme="light" aria-pressed="false">light</button></div>
</header>
<div class="mk-sec"><p>Drawn with switchyard-ui's real stylesheet and icons (<code>{CSS_HREF}</code>) inside the kit's shell, with demo data at 14:06 matching the suite pages mockup. Two components do not exist in switchyard-ui yet and are marked <span class="mk-new">NEW COMPONENT</span>: the run strip and the day timeline (styles prefixed <code>hw-</code> in this page). Product: <b>headway</b>, menu Jobs · Today · Executions · Health.</p></div>
{''.join(body)}
<section class="mk-end" id="decisions">
<h2>Statuses → tones (proposed)</h2>
<table><tr><th>status</th><th>tone</th><th>badge</th></tr>{tones}</table>
<p>Missed and too long share the warning tone (too long striped, as a partial outcome); a skipped run is info, since the policy did its job. To confirm.</p>
</section>
<script>
document.querySelectorAll('[data-mk-theme]').forEach(function (button) {{
  button.addEventListener('click', function () {{
    document.documentElement.dataset.theme = button.dataset.mkTheme;
    document.querySelectorAll('[data-mk-theme]').forEach(function (b) {{ b.setAttribute('aria-pressed', String(b === button)); }});
  }});
}});
</script>
</body>
</html>
'''


(HERE / 'screens.html').write_text(page(), encoding='utf-8')
print('written', HERE / 'screens.html')

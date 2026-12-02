<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$account = $props['account'] ?? null;
$active = $props['active'] ?? null;
$open = $props['open'] ?? null;
$onClose = $props['onClose'] ?? null;
$navigate = $props['navigate'] ?? null;
$openReport = $props['openReport'] ?? null;
$pendingCount = (int)($props['pendingCount'] ?? 0);
$detailFrom = (string)($_GET['from'] ?? 'dashboard');
if (!in_array($detailFrom, ['dashboard', 'reviews', 'academic', 'finance-monitoring'], true)) $detailFrom = 'dashboard';
$awardeeMenu = [['key' => 'dashboard','label' => 'Dashboard','icon' => 'grid'],['key' => 'profile','label' => 'Profil','icon' => 'user'],['key' => 'transcript','label' => 'Transkrip Semester','icon' => 'book'],['key' => 'report','label' => 'Laporan Bulanan','icon' => 'file'],['key' => 'finance','label' => 'Keuangan','icon' => 'wallet'],['key' => 'recap','label' => 'Rekapitulasi','icon' => 'chart']];
$staffMenu = (jtruth((jget($account, 'role') === 'coordinator')) ? [
    ['key' => 'dashboard','label' => 'Dashboard','icon' => 'grid'],
    ['key' => 'reviews','label' => 'Pemeriksaan Laporan','icon' => 'file'],
    ['key' => 'academic','label' => 'Akademik & KHS','icon' => 'book'],
    ['key' => 'finance-monitoring','label' => 'Keuangan Awardee','icon' => 'wallet'],
    ['key' => 'awardees','label' => 'Rekap Awardee','icon' => 'users'],
    ['key' => 'account','label' => 'Profil Saya','icon' => 'user'],
] : [['key' => 'dashboard','label' => 'Dashboard','icon' => 'grid'],['key' => 'monitoring','label' => 'Monitoring Awardee','icon' => 'chart']]);
$menu = (jtruth((jget($account, 'role') === 'awardee')) ? $awardeeMenu : $staffMenu);
extract(view_context('Sidebar', get_defined_vars()), EXTR_OVERWRITE);
return tag('aside', ['class' => ('fixed inset-y-0 left-0 z-40 flex w-[252px] flex-col border-r border-emerald-950/10 bg-[#fbfcf9] transition-transform duration-300 lg:translate-x-0 ' . jstr((jtruth($open) ? 'translate-x-0' : '-translate-x-full')) . '')], [tag('div', ['class' => 'flex h-[78px] items-center gap-3 border-b border-slate-200/70 px-6'], [tag('img', ['src' => '/logo-bezakat.png','alt' => '', 'width' => 40, 'height' => 40, 'class' => 'h-10 w-10 shrink-0 object-contain']),tag('div', [], [tag('p', ['class' => 'text-[16px] font-extrabold tracking-tight text-emerald-950'], ['SIM-BEZAKAT']),tag('p', ['class' => 'text-[8px] font-bold uppercase tracking-[.17em] text-emerald-700/60'], ['Monitoring Portal'])]),tag('button', ['class' => 'ml-auto text-slate-500 lg:hidden','data-action' => 'close-menu'], [view('Icon', ['name' => 'close','children' => fragment([])])])]),tag('nav', ['class' => 'flex-1 overflow-y-auto px-3 py-5'], [tag('p', ['class' => 'mb-3 px-3 text-[9px] font-extrabold uppercase tracking-[.16em] text-slate-400'], ['Menu Utama']),jmethod($menu, 'map', jfn(get_defined_vars(), function($__scope, $item = null) { extract($__scope, EXTR_SKIP); $key = jget($item, 'key');
$itemActive = ($active === $key)
    || ($key === 'recap' && $active === 'recap-detail')
    || (($key === 'awardees' || $key === 'monitoring') && $active === 'staff-detail')
    || ($active === 'coordinator-detail' && $key === $detailFrom);
return tag('button', ['data-nav' => $key,'class' => ('mb-1 flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left text-xs font-semibold transition ' . jstr((jtruth($itemActive) ? 'bg-emerald-100/70 font-extrabold text-emerald-900' : 'text-slate-500 hover:bg-white hover:text-emerald-800')) . '')], [view('Icon', ['name' => jget($item, 'icon'),'class' => 'h-[18px] w-[18px]','children' => fragment([])]),jget($item, 'label'),($key === 'report' ? tag('span', ['class' => 'ml-auto h-2 w-2 rounded-full bg-amber-400'], []) : ($key === 'reviews' && $pendingCount > 0 ? tag('span', ['class' => 'ml-auto rounded-full bg-amber-100 px-2 py-1 text-[9px] font-extrabold text-amber-800'], [$pendingCount]) : null))]); }))]),tag('div', ['class' => 'm-3 rounded-2xl border border-emerald-900/10 bg-white p-4'], [tag('div', ['class' => 'flex items-center gap-3'], [view('Avatar', ['ownPhoto' => jget($account, 'role') === 'awardee','name' => jget($account, 'name'),'children' => fragment([])]),tag('div', ['class' => 'min-w-0'], [tag('p', ['class' => 'truncate text-xs font-extrabold text-slate-800'], [jget($account, 'name')]),tag('p', ['class' => 'mt-0.5 truncate text-[9px] font-semibold text-emerald-700'], [jget($account, 'roleLabel')])])])])]);

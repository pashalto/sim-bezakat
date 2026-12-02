<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$name = $props['name'] ?? null;
$size = $props['size'] ?? 'normal';
$photoUrl = safe_photo_url((string)($props['photoUrl'] ?? ''));

extract(view_context('Avatar', get_defined_vars()), EXTR_OVERWRITE);
$content = $photoUrl !== ''
    ? tag('img', ['src' => $photoUrl, 'alt' => 'Foto '.jstr($name), 'class' => 'h-full w-full object-cover'])
    : helper('initials', $name);
return tag('span', [
    'data-own-avatar' => !empty($props['ownPhoto']) ? '' : null,
    'class' => ('grid overflow-hidden shrink-0 place-items-center rounded-full bg-gradient-to-br from-emerald-100 to-amber-50 font-extrabold text-emerald-800 ' . jstr((jtruth(($size === 'small')) ? 'h-9 w-9 text-[10px]' : 'h-10 w-10 text-xs')) . ''),
], [$content]);

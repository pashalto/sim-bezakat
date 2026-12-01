<?php
declare(strict_types=1);
$label = $props['label'] ?? '';
$value = $props['value'] ?? '';
$type = $props['type'] ?? 'text';
$required = $props['required'] ?? false;
$attrs = [
    'name'=>$props['name'] ?? null, 'class'=>'form-input',
    'required'=>$required, 'readonly'=>$props['readonly'] ?? false,
    'maxlength'=>$props['maxlength'] ?? null,
];
$control = $type === 'textarea'
    ? tag('textarea', $attrs + ['rows'=>3], [$value])
    : tag('input', $attrs + ['type'=>$type, 'value'=>$value, 'max'=>$type === 'date' ? date('Y-m-d') : null]);
return tag('label', ['class'=>$type === 'textarea' ? 'sm:col-span-2' : ''], [
    tag('span', ['class'=>'mb-2 block text-[11px] font-bold text-slate-700'], [$label.($required ? ' *' : '')]),
    $control,
]);
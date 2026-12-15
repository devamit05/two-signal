{{-- Replay nested form data as hidden fields. Expects: $fields --}}
@php
    $renderHidden = function ($data, $prefix = '') use (&$renderHidden) {
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';
            if (is_array($value)) {
                $renderHidden($value, $name);
                continue;
            }
            if ($value === null || $value === false || $value === '') {
                continue;
            }
            if ($value === true) {
                $value = '1';
            }
            echo '<input type="hidden" name="'.e($name).'" value="'.e((string) $value).'">'."\n";
        }
    };
    $renderHidden($fields ?? []);
@endphp

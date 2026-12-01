@props(['disabled' => false])

<textarea @disabled($disabled) {{ $attributes->merge(['autocomplete' => 'off', 'class' => 'rounded-lg border-gray-200 bg-white shadow-xs placeholder:text-gray-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 disabled:bg-gray-50 disabled:text-gray-500', 'rows' => 3]) }}>{{ $slot }}</textarea>

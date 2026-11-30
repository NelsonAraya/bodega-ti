<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold transition ease-in-out duration-150 focus:outline-none focus:ring-4 disabled:opacity-50 bg-indigo-600 text-white shadow-xs hover:bg-indigo-500 active:bg-indigo-700 focus:ring-indigo-200']) }}>
    {{ $slot }}
</button>

<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold transition ease-in-out duration-150 focus:outline-none focus:ring-4 disabled:opacity-50 bg-red-500 text-white shadow-xs hover:bg-red-600 active:bg-red-700 focus:ring-red-200']) }}>
    {{ $slot }}
</button>

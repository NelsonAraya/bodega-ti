<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold transition ease-in-out duration-150 focus:outline-none focus:ring-4 disabled:opacity-50 border border-gray-200 bg-white text-gray-700 shadow-xs hover:bg-gray-50 hover:border-gray-300 focus:ring-indigo-100']) }}>
    {{ $slot }}
</button>

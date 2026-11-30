@if (session('success'))
    <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)"
         class="mb-4 flex items-start justify-between rounded-lg border shadow-xs border-green-200 bg-green-50 px-4 py-3.5 text-sm text-green-800">
        <span>{{ session('success') }}</span>
        <button type="button" @click="show = false" class="ms-4 text-green-600 hover:text-green-800">&times;</button>
    </div>
@endif

@if (session('warning'))
    <div x-data="{ show: true }" x-show="show"
         class="mb-4 flex items-start justify-between rounded-lg border shadow-xs border-orange-200 bg-orange-50 px-4 py-3.5 text-sm text-orange-800">
        <span>{{ session('warning') }}</span>
        <button type="button" @click="show = false" class="ms-4 text-orange-600 hover:text-orange-800">&times;</button>
    </div>
@endif

@if (session('error'))
    <div x-data="{ show: true }" x-show="show"
         class="mb-4 flex items-start justify-between rounded-lg border shadow-xs border-red-200 bg-red-50 px-4 py-3.5 text-sm text-red-800">
        <span>{{ session('error') }}</span>
        <button type="button" @click="show = false" class="ms-4 text-red-600 hover:text-red-800">&times;</button>
    </div>
@endif

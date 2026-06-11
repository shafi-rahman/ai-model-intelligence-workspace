<template>
  <div class="flex min-h-full items-center justify-center px-4 py-12">
    <div class="w-full max-w-md">
      <div class="mb-8 text-center">
        <h1 class="text-2xl font-bold text-brand-600">AMIW</h1>
        <p class="mt-1 text-sm text-slate-500">Ask Once. Compare Many. Choose the Best.</p>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
        <slot />
      </div>
    </div>
  </div>
</template>

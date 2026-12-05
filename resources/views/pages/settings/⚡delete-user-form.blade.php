<?php

use Livewire\Component;

new class extends Component {}; ?>

<section class="my-6">

    <div
        class="overflow-hidden rounded-2xl border border-red-200 bg-white shadow-sm dark:border-red-500/20 dark:bg-zinc-900">
        {{-- Header --}}
        <div class="border-b border-red-100 bg-red-50/50 px-6 py-5 dark:border-red-500/10 dark:bg-red-500/5">
            <div class="flex items-center gap-4">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-red-100 text-red-600 dark:bg-red-500/10 dark:text-red-400">
                    <flux:icon.trash class="size-5" />
                </div>

                <div class="min-w-0">
                    <flux:heading size="lg">
                        {{ __('app.delete_account.title') }}
                    </flux:heading>

                    <flux:text class="mt-1 text-sm text-red-700/80 dark:text-red-400/80">
                        {{ __('app.delete_account.description') }}
                    </flux:text>
                </div>
            </div>
        </div>

        {{-- Content --}}
        <div class="px-6 py-6">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-2xl">
                    <flux:text class="font-medium">
                        {{ __('app.delete_account.permanently_delete') }}
                    </flux:text>

                    <flux:text class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('app.delete_account.permanently_delete_description') }}
                    </flux:text>
                </div>

                {{-- Trigger --}}
                <flux:modal.trigger name="confirm-user-deletion">
                    <flux:button variant="danger" x-data
                        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')" class="shrink-0">
                        <flux:icon.trash class="size-4" />
                        {{ __('app.delete_account.delete') }}
                    </flux:button>
                </flux:modal.trigger>
            </div>
        </div>
    </div>

    <livewire:pages::settings.delete-user-modal />

</section>

<?php

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && !Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return !Auth::user() instanceof MustVerifyEmail || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
};
?>

<section class="w-full">

    @include('partials.settings-heading')

    <flux:heading class="sr-only">
        {{ __('app.profile.settings') }}
    </flux:heading>

    <x-pages::settings.layout :heading="__('app.profile.title')" :subheading="__('app.profile.subtitle')">
        <div class="mt-6 overflow-hidden rounded-2xl bg-white dark:bg-zinc-900">
            {{-- Header --}}
            <div class="border-b border-zinc-200 px-6 py-5 dark:border-zinc-700">
                <div class="flex items-center gap-4">
                    <div
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <flux:icon.user class="size-5" />
                    </div>

                    <div>
                        <flux:heading size="lg">
                            {{ __('app.profile.information') }}
                        </flux:heading>

                        <flux:text class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('app.profile.information_description') }}
                        </flux:text>
                    </div>
                </div>
            </div>

            {{-- Form --}}
            <form wire:submit="updateProfileInformation" class="space-y-6 px-6 py-6">
                <div class="space-y-6">
                    {{-- Informasi Profil --}}
                    <div class="grid gap-5 sm:grid-cols-2">
                        {{-- Nama --}}
                        <div>
                            <flux:input wire:model="name" :label="__('app.profile.name')" type="text" required
                                autofocus autocomplete="name" :placeholder="__('app.profile.name_placeholder')" />
                        </div>

                        {{-- Peran --}}
                        <div class="space-y-2">
                            <flux:label>{{ __('app.profile.role') }}</flux:label>

                            <div
                                class="flex h-10 items-center gap-2.5 rounded-lg border border-zinc-200 bg-white px-3 dark:border-zinc-700 dark:bg-zinc-900">
                                <flux:icon.shield-check class="size-4 shrink-0 text-zinc-500" />

                                <flux:badge size="sm" :color="auth()->user()->role->color()">
                                    {{ auth()->user()->role->label() }}
                                </flux:badge>
                            </div>
                        </div>
                    </div>

                    {{-- Email --}}
                    <div class="space-y-3">
                        <flux:input wire:model="email" :label="__('app.profile.email')" type="email"
                            autocomplete="email" :placeholder="__('app.profile.email_placeholder')" disabled />

                        @if ($this->hasUnverifiedEmail)
                            <div
                                class="flex gap-3 rounded-lg border border-amber-200/80 bg-amber-50/70 p-4 dark:border-amber-500/20 dark:bg-amber-500/5">
                                <div
                                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-amber-100 dark:bg-amber-500/10">
                                    <flux:icon.exclamation-triangle class="size-4 text-amber-700 dark:text-amber-400" />
                                </div>

                                <div class="min-w-0 flex-1 space-y-1">
                                    <flux:text class="text-sm font-medium text-amber-900 dark:text-amber-300">
                                        {{ __('app.profile.email_unverified') }}
                                    </flux:text>

                                    <flux:text class="text-xs leading-relaxed text-amber-800/80 dark:text-amber-400/80">
                                        {{ __('app.profile.email_unverified_description') }}
                                    </flux:text>

                                    <flux:link
                                        class="inline-flex pt-1 text-xs font-semibold text-amber-800 underline underline-offset-4 hover:text-amber-950 dark:text-amber-300 dark:hover:text-amber-200"
                                        wire:click.prevent="resendVerificationNotification">
                                        {{ __('app.profile.resend_verification') }}
                                    </flux:link>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Footer --}}
                <div
                    class="flex flex-col-reverse gap-3 border-t border-zinc-200 pt-5 sm:flex-row sm:items-center sm:justify-end dark:border-zinc-700">
                    <flux:button variant="primary" type="submit" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="updateProfileInformation">
                            {{ __('app.profile.save_changes') }}
                        </span>

                        <span wire:loading wire:target="updateProfileInformation">
                            {{ __('app.profile.saving') }}
                        </span>
                    </flux:button>
                </div>
            </form>
        </div>

        @if ($this->showDeleteUser)
            <div class="mt-6">
                <livewire:pages::settings.delete-user-form />
            </div>
        @endif

    </x-pages::settings.layout>

</section>

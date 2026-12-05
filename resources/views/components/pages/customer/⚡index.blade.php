<?php

use App\Livewire\Concerns\WithSorting;
use App\Models\Member;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;
    use WithSorting;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public int $perPage = 10;

    public function mount(): void
    {
        $this->authorize('view-customers');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        return [
            'customers' => Member::query()
                ->withCount([
                    'loans as loans_count' => fn($query) => $query->isCustomer(),
                ])
                ->whereHas('loans', function ($query) {
                    $query->isCustomer();
                })
                ->search($this->search)
                ->orderBy($this->sortField, $this->sortDirection)
                ->paginate($this->perPage),
        ];
    }
};
?>

<div class="space-y-5">
    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('app.customer.title') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('app.customer.subtitle') }}
        </flux:text>
    </div>

    {{-- Search --}}
    <flux:card class="border-none! p-4">
        <div class="max-w-xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                :placeholder="__('app.customer.search')" />
        </div>
    </flux:card>

    {{-- Table --}}
    <flux:card class="overflow-hidden border-none!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-12">
                    #
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('npk')">
                    <div class="flex items-center gap-1">
                        {{ __('app.customer.npk') }}

                        @include('components.sort-icon', [
                            'field' => 'npk',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column>
                    {{ __('app.customer.name') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('app.customer.phone') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('app.customer.loan_count') }}
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('date_birth')">
                    <div class="flex items-center gap-1">
                        {{ __('app.customer.age') }}

                        @include('components.sort-icon', [
                            'field' => 'date_birth',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column>
                    {{ __('app.customer.gender') }}
                </flux:table.column>

                <flux:table.column align="center">
                    {{ __('app.actions.action') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($customers as $customer)
                    <flux:table.row wire:key="customer-{{ $customer->id }}"
                        class="transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        {{-- No --}}
                        <flux:table.cell class="text-zinc-500">
                            {{ $customers->firstItem() + $loop->index }}
                        </flux:table.cell>

                        {{-- NPK --}}
                        <flux:table.cell>
                            <span class="font-medium whitespace-nowrap">
                                {{ $customer->npk }}
                            </span>
                        </flux:table.cell>

                        {{-- Name --}}
                        <flux:table.cell>
                            <span class="truncate font-medium">
                                {{ $customer->name }}
                            </span>
                        </flux:table.cell>

                        {{-- Phone --}}
                        <flux:table.cell>
                            <span>{{ $customer->phone }}</span>
                        </flux:table.cell>

                        {{-- Loan Count --}}
                        <flux:table.cell>
                            <flux:badge color="zinc" size="sm">
                                {{ $customer->loans_count }}
                            </flux:badge>
                        </flux:table.cell>

                        {{-- Age --}}
                        <flux:table.cell>
                            <span class="whitespace-nowrap">
                                {{ __('app.customer.age_value', ['count' => $customer->age]) }}
                            </span>
                        </flux:table.cell>

                        {{-- Gender --}}
                        <flux:table.cell>
                            <flux:badge :color="$customer->gender->color()" size="sm">
                                {{ $customer->gender->label() }}
                            </flux:badge>
                        </flux:table.cell>

                        {{-- Actions --}}
                        <flux:table.cell>
                            <div class="flex justify-center">
                                <flux:button size="sm" variant="ghost" icon="eye"
                                    :href="route('customer.show', $customer)">
                                    {{ __('app.actions.view') }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    {{-- Empty State --}}
                    <flux:table.row>
                        <flux:table.cell colspan="8">
                            <div class="flex flex-col items-center justify-center py-12 text-center">
                                <flux:icon name="users" class="size-10 text-zinc-400" />

                                <flux:heading size="sm" class="mt-3">
                                    {{ __('app.customer.empty') }}
                                </flux:heading>

                                <flux:text class="mt-1">
                                    {{ __('app.customer.empty_description') }}
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Pagination --}}
    {{ $customers->links() }}
</div>

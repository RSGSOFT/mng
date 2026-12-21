<?php

namespace App\Livewire\Departments;

use App\Models\Department;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class Index extends Component
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Department::class);
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        $search = mb_strtolower(trim($this->search));

        $departments = Department::query()
            ->withCount('members')
            ->when($this->status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        if ($search === '') {
            return $departments;
        }

        return $departments->filter(
            fn (Department $department): bool => str_contains(mb_strtolower($department->displayName().' '.$department->code), $search),
        )->values();
    }

    public function render(): View
    {
        return view('livewire.departments.index')->title(__('departments.title'));
    }
}

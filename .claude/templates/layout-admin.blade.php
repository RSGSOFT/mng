{{--
    TEMPLATE: admin shell. REFERENCE MIRROR of resources/views/layouts/app.blade.php.

    Do not copy this into the app: the shell already exists. New staff pages are full-page
    Livewire components that use it:

        #[Layout('layouts.app')]
        class Index extends Component
        {
            public function render(): View
            {
                return view('livewire.widgets.index', [...])->title(__('widgets.title'));
            }
        }

    ->title() fills BOTH the <title> (partials/head: "Title · CRM") and the topbar <h1>.
    So inside a page view the record name is an <h2> and sections are <h2>/<h3>; never add another <h1>.

    Moving parts:
    - partials/head: meta, @fonts, @vite, runtime theme <style nonce>, @livewireStyles.
    - partials/sidebar-nav: built from config/navigation.php (sections > items > children),
      filtered by Policy `can`. Adding a page to the menu = one entry there plus
      lang/{uz,ru,en}/nav.php keys. Never hard-code links in the sidebar.
    - x-nav-link: active = white-on-red pill (bg-brand-600 text-white) + aria-current="page";
      "soon" items are disabled spans with a "Soon" tag.
    - Mobile (< lg): sidebar is off-canvas (Alpine sidebarOpen), backdrop bg-ink/60, Escape closes.
    - Topbar: hamburger (lg:hidden), compact logo, page title h1, x-locale-switcher, user menu
      (initials avatar bg-ink, cabinet link, logout POST form).
    - Alpine runs the CSP-safe build: keep x-/@ expressions to simple assignments/toggles;
      anything bigger goes into an Alpine.data() component in resources/js/app.js.

    Known gap (also in the real layout): there is no skip-to-content link. If you add one, add it
    to resources/views/layouts/app.blade.php, then mirror it here.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head')
</head>
<body class="h-full">
    <div x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false" class="min-h-full">
        {{-- Mobile backdrop --}}
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-30 bg-ink/60 lg:hidden"
            @click="sidebarOpen = false"
            aria-hidden="true"
        ></div>

        {{-- Sidebar (silver). z-40; topbar is z-20; page-level modals use z-40 and come later in the DOM. --}}
        <aside
            id="sidebar"
            class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-sidebar transition-transform duration-200 lg:translate-x-0"
            :class="{ 'translate-x-0': sidebarOpen, '-translate-x-full': !sidebarOpen }"
            aria-label="{{ __('common.main_navigation') }}"
        >
            <div class="flex h-16 items-center justify-between border-b border-sidebar-line px-5">
                <a href="{{ route('dashboard') }}" wire:navigate><x-brand sidebar /></a>
                <button type="button" class="rounded-md p-1.5 text-sidebar-text hover:bg-sidebar-line lg:hidden" @click="sidebarOpen = false">
                    <span class="sr-only">{{ __('common.close_sidebar') }}</span>
                    <x-icon name="close" />
                </button>
            </div>

            @include('partials.sidebar-nav')

            <div class="border-t border-sidebar-line px-5 py-4 text-xs text-sidebar-muted">
                {{ __('common.phase') }}
            </div>
        </aside>

        <div class="flex min-h-full flex-col lg:pl-64">
            {{-- Topbar --}}
            <header class="sticky top-0 z-20 flex h-16 items-center gap-4 border-b border-line bg-surface px-4 sm:px-6">
                <button
                    type="button"
                    class="-ml-1 rounded-md p-2 text-ink hover:bg-neutral-100 lg:hidden"
                    @click="sidebarOpen = true"
                    aria-controls="sidebar"
                    :aria-expanded="sidebarOpen.toString()"
                >
                    <span class="sr-only">{{ __('common.open_sidebar') }}</span>
                    <x-icon name="menu" class="size-6" />
                </button>

                <a href="{{ route('dashboard') }}" wire:navigate class="lg:hidden"><x-brand :size="32" :wordmark="false" /></a>

                <h1 class="flex-1 truncate text-lg font-semibold text-ink">{{ $title ?? '' }}</h1>

                <x-locale-switcher />

                @auth
                    <div x-data="{ open: false }" class="relative" @click.outside="open = false">
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-full py-1 pr-2 pl-1 hover:bg-neutral-100"
                            @click="open = !open"
                            :aria-expanded="open.toString()"
                            aria-haspopup="menu"
                        >
                            <span class="grid size-8 place-items-center rounded-full bg-ink text-xs font-semibold text-white">{{ auth()->user()->initials() }}</span>
                            <span class="hidden text-left sm:block">
                                <span class="block text-sm leading-tight font-medium text-ink">{{ auth()->user()->name }}</span>
                                <span class="block text-xs leading-tight text-muted">{{ auth()->user()->role?->label() }}</span>
                            </span>
                            <x-icon name="chevron-down" class="size-4 text-muted" />
                        </button>

                        <div
                            x-show="open"
                            x-cloak
                            x-transition
                            class="absolute right-0 mt-2 w-56 overflow-hidden rounded-md border border-line bg-surface shadow-lg"
                            role="menu"
                        >
                            <div class="border-b border-line px-4 py-3">
                                <p class="truncate text-sm font-medium text-ink">{{ auth()->user()->name }}</p>
                                <p class="truncate text-xs text-muted">{{ auth()->user()->email }}</p>
                            </div>
                            <a href="{{ route('cabinet') }}" wire:navigate class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-ink hover:bg-brand-50 hover:text-brand-700" role="menuitem">
                                <x-icon name="contact" class="size-4" />
                                {{ __('telegram.cabinet.title') }}
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-ink hover:bg-brand-50 hover:text-brand-700" role="menuitem">
                                    <x-icon name="logout" class="size-4" />
                                    {{ __('common.log_out') }}
                                </button>
                            </form>
                        </div>
                    </div>
                @endauth
            </header>

            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>

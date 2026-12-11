<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('dashboard') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
                <x-app-logo class="size-8" href="#"></x-app-logo>
            </a>

            @php($u = auth()->user())

            @if ($u->escuela)
                <div class="px-2 text-xs text-zinc-500">{{ $u->escuela->nombre_corto ?: $u->escuela->nombre }}</div>
            @endif

            <flux:navlist variant="outline">
                @if ($u->esSuperadmin())
                    <flux:navlist.group heading="Sistema" class="grid">
                        <flux:navlist.item icon="building-library" :href="route('admin.escuelas')" :current="request()->routeIs('admin.escuela*')" wire:navigate>Escuelas</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('admin.usuarios')" :current="request()->routeIs('admin.usuario*')" wire:navigate>Maestras y directivos</flux:navlist.item>
                        <flux:navlist.item icon="list-bullet" :href="route('admin.grados-divisiones')" :current="request()->routeIs('admin.grados-divisiones')" wire:navigate>Grados y divisiones</flux:navlist.item>
                    </flux:navlist.group>
                @endif

                @if ($u->esDirectivo() || $u->esMaestra())
                    <flux:navlist.group heading="Portadas" class="grid">
                        <flux:navlist.item icon="academic-cap" :href="route('cursos.index')" :current="request()->routeIs('cursos.*') && ! request()->routeIs('cursos.cobros*')" wire:navigate>
                            {{ $u->esMaestra() ? 'Mis cursos' : 'Cursos y portadas' }}
                        </flux:navlist.item>
                        <flux:navlist.item icon="photo" :href="route('biblioteca')" :current="request()->routeIs('biblioteca')" wire:navigate>Biblioteca de imágenes</flux:navlist.item>
                    </flux:navlist.group>

                    <flux:navlist.group heading="Plata del curso" class="grid">
                        <flux:navlist.item icon="banknotes" :href="route('cobros.index')" :current="request()->routeIs('cobros.*', 'cursos.cobros*')" wire:navigate>Cobros y gastos</flux:navlist.item>
                    </flux:navlist.group>
                @endif

                @if ($u->esDirectivo())
                    <flux:navlist.group heading="Escuela" class="grid">
                        <flux:navlist.item icon="building-office" :href="route('escuela.datos')" :current="request()->routeIs('escuela.datos')" wire:navigate>Datos y logo</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('escuela.maestras')" :current="request()->routeIs('escuela.maestras')" wire:navigate>Maestras y directivos</flux:navlist.item>
                        <flux:navlist.item icon="rectangle-stack" :href="route('escuela.cursos')" :current="request()->routeIs('escuela.cursos')" wire:navigate>Alta de cursos</flux:navlist.item>
                    </flux:navlist.group>
                @endif
            </flux:navlist>

            <flux:navlist variant="outline">
                <flux:navlist.item icon="book-open" :href="route('manual')" target="_blank">Manual de uso</flux:navlist.item>
            </flux:navlist>

            <flux:spacer />

            @unless ($u->esSuperadmin())
                <div class="space-y-3 px-2">
                    <livewire:selector-escuela />
                    <livewire:selector-anio />
                </div>
            @endunless

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Mi cuenta</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Mi cuenta</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>

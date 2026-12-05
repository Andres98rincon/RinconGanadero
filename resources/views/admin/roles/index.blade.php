@extends('layouts.app')

@section('title', 'Roles')

@php
    $roleLooks = [
        \App\AccessControl::SUPER_ADMIN_ROLE => ['icon' => 'crown', 'tone' => 'amber', 'description' => 'Acceso completo a todo el sistema, siempre.'],
        \App\AccessControl::ADMIN_ROLE => ['icon' => 'roles', 'tone' => 'violet', 'description' => 'Administra fincas, equipo, finanzas y configuración.'],
        \App\AccessControl::OPERATOR_ROLE => ['icon' => 'user-cog', 'tone' => 'blue', 'description' => 'Registra el trabajo diario del hato en campo.'],
    ];
    $groupMeta = \App\AccessControl::PERMISSION_GROUPS;
@endphp

@section('content')
    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Control de acceso</div>
            <h1>Roles</h1>
            <p class="page-subtitle">Agrupa permisos para administrar qué puede consultar y operar cada equipo.</p>
        </div>
        @can('create', Spatie\Permission\Models\Role::class)
            <a class="button button-primary" href="{{ route('admin.roles.create') }}"><span aria-hidden="true">+</span> Crear rol</a>
        @endcan
    </div>

    <section class="rl-grid" aria-label="Roles y permisos">
        @foreach ($roles as $role)
            @php
                $isSystem = in_array($role->name, $systemRoles, true);
                $isSuperAdmin = $role->name === \App\AccessControl::SUPER_ADMIN_ROLE;
                $look = $roleLooks[$role->name] ?? ['icon' => 'users', 'tone' => 'green', 'description' => 'Rol personalizado para tu equipo.'];
                $coverage = $isSuperAdmin || $totalPermissions === 0 ? 100 : (int) round($role->permissions_count / $totalPermissions * 100);
                $roleGroups = $role->permissions->countBy(fn ($permission) => str($permission->name)->before('.')->toString());
            @endphp
            <article class="rl-card tone-{{ $look['tone'] }}" style="--card-index: {{ $loop->index }}">
                <header class="rl-card-head">
                    <span class="rl-card-icon">@include('admin.roles.partials.group-icon', ['group' => $look['icon']])</span>
                    <div class="rl-card-title">
                        <h2>{{ str($role->name)->replace(['-', '_'], ' ')->title() }}</h2>
                        <p>{{ $look['description'] }}</p>
                    </div>
                    @if ($isSystem)
                        <span class="rl-badge" title="Rol base protegido">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                            Sistema
                        </span>
                    @endif
                </header>

                <div class="rl-stats">
                    <div class="rl-stat">
                        <span class="rl-stat-label">Permisos</span>
                        <strong>{{ $isSuperAdmin ? 'Todos' : number_format($role->permissions_count).' de '.number_format($totalPermissions) }}</strong>
                        <span class="rl-meter" role="img" aria-label="{{ $coverage }} % de los permisos"><i style="--fill: {{ $coverage }}%"></i></span>
                    </div>
                    <div class="rl-stat">
                        <span class="rl-stat-label">Usuarios</span>
                        <strong>{{ number_format($role->users->count()) }}</strong>
                        <span class="rl-avatars">
                            @forelse ($role->users->take(4) as $user)
                                <span class="rl-avatar" title="{{ $user->name }}">{{ str($user->name)->substr(0, 1)->upper() }}</span>
                            @empty
                                <span class="rl-avatars-empty">Sin usuarios</span>
                            @endforelse
                            @if ($role->users->count() > 4)
                                <span class="rl-avatar rl-avatar-more">+{{ $role->users->count() - 4 }}</span>
                            @endif
                        </span>
                    </div>
                </div>

                @if ($isSuperAdmin)
                    <p class="rl-all-access">Tiene acceso total mediante Gate; no necesita permisos asignados.</p>
                @elseif ($roleGroups->isNotEmpty())
                    <ul class="rl-groups" aria-label="Áreas con acceso">
                        @foreach ($groupMeta as $groupKey => $meta)
                            @if ($roleGroups->has($groupKey))
                                <li class="tone-{{ $meta['tone'] }}" title="{{ $meta['label'] }}: {{ $roleGroups[$groupKey] }} permiso(s)">
                                    @include('admin.roles.partials.group-icon', ['group' => $groupKey])
                                    {{ $meta['label'] }}
                                    <b>{{ $roleGroups[$groupKey] }}</b>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                @else
                    <p class="rl-all-access">Todavía no tiene permisos asignados.</p>
                @endif

                <footer class="rl-card-foot">
                    @if (! $isSystem)
                        @can('update', $role)
                            <a class="button button-secondary button-small" href="{{ route('admin.roles.edit', $role) }}">Editar permisos</a>
                        @endcan
                        @can('delete', $role)
                            <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" data-confirm="¿Eliminar el rol {{ $role->name }}?">
                                @csrf
                                @method('DELETE')
                                <button class="button button-danger button-small" type="submit">Eliminar</button>
                            </form>
                        @endcan
                    @else
                        <span class="rl-protected">Rol protegido</span>
                    @endif
                </footer>
            </article>
        @endforeach
    </section>
    <div class="role-notice permission-note">Los roles base del sistema están protegidos. El superadministrador siempre conserva acceso completo mediante Gate.</div>
@endsection

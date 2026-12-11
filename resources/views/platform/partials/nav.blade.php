@php
    $platformLinks = [
        ['route' => 'platform.index', 'match' => ['platform.index', 'platform.tenants.*'], 'label' => 'Clientes'],
        ['route' => 'platform.payments.index', 'match' => ['platform.payments.*', 'platform.invoices.*'], 'label' => 'Pagos', 'badge' => $pendingPlatformPayments ?? 0],
        ['route' => 'platform.support.index', 'match' => ['platform.support.*'], 'label' => 'PQR', 'badge' => \App\Models\SupportTicket::query()->whereIn('status', ['open', 'waiting'])->count()],
        ['route' => 'platform.announcements.create', 'match' => ['platform.announcements.*'], 'label' => 'Avisos'],
        ['route' => 'platform.reports.index', 'match' => ['platform.reports.*'], 'label' => 'Reportes y facturas'],
        ['route' => 'platform.plans.index', 'match' => ['platform.plans.*'], 'label' => 'Planes y módulos'],
        ['route' => 'platform.coupons.index', 'match' => ['platform.coupons.*'], 'label' => 'Cupones'],
        ['route' => 'platform.settings.edit', 'match' => ['platform.settings.*'], 'label' => 'Configuración'],
    ];
@endphp
<nav class="pl-tabs" aria-label="Secciones de la plataforma">
    @foreach ($platformLinks as $link)
        <a class="pl-tab {{ request()->routeIs(...$link['match']) ? 'is-active' : '' }}" href="{{ route($link['route']) }}" @if (request()->routeIs(...$link['match'])) aria-current="page" @endif>
            {{ $link['label'] }}
            @if (($link['badge'] ?? 0) > 0)<span class="pl-tab-badge">{{ $link['badge'] }}</span>@endif
        </a>
    @endforeach
</nav>

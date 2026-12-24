<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tami – Đặt đồ ăn online')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/cafe.css') }}" rel="stylesheet">
    @stack('head')
</head>
<body>
@php($cartCount = app(\App\Services\CartService::class)->count())

<div class="app-shell">
    <div class="row g-0">
        {{-- Sidebar danh mục --}}
        <aside class="col-lg-2 side">
            <a href="{{ route('home') }}" class="brand mb-2">
                <svg viewBox="0 0 64 64"><path d="M6 44a26 26 0 0 1 52 0z" fill="#ff9800"/><rect x="2" y="44" width="60" height="6" rx="3" fill="#ff9800"/><circle cx="32" cy="14" r="4" fill="#ff9800"/></svg>
                Tami
            </a>

            <div class="side-label">Menu chính</div>
            <div class="side-list">
                <a href="{{ route('home') }}" class="side-item {{ request()->routeIs('home') ? 'active' : '' }}"><span class="ico">🏠</span>Trang chủ</a>
                <a href="{{ route('shop.index') }}" class="side-item {{ request()->routeIs('shop.*') && !request('category') ? 'active' : '' }}"><span class="ico">🍽️</span>Tất cả món</a>
                <x-sidebar-categories />
            </div>
        </aside>

        <main class="col-lg-10 app-main">
            <div class="topbar">
                <form class="searchbox" action="{{ route('shop.index') }}" method="GET">
                    <span>🔍</span>
                    <input type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Tìm món ăn theo tên...">
                    <a href="{{ route('shop.index') }}" class="btn btn-sm text-muted" title="Bộ lọc nâng cao">⚙️</a>
                </form>

                <a href="{{ route('cart.index') }}" class="icon-btn" title="Giỏ hàng">🛒
                    @if($cartCount > 0)<span class="dot">{{ $cartCount }}</span>@endif
                </a>

                @auth
                    <div class="dropdown">
                        <button class="icon-btn" data-bs-toggle="dropdown" title="Tài khoản">👤</button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-2">
                            <li class="px-3 py-1 small text-muted">{{ auth()->user()->name }}</li>
                            <li><a class="dropdown-item rounded-3" href="{{ route('orders.index') }}">📦 Đơn hàng của tôi</a></li>
                            <li><a class="dropdown-item rounded-3" href="{{ route('profile.edit') }}">⚙️ Thông tin cá nhân</a></li>
                            @if(auth()->user()->canManageOrders())
                                <li><a class="dropdown-item rounded-3" href="{{ route('admin.dashboard') }}">🛠️ Trang quản trị</a></li>
                            @endif
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">@csrf
                                    <button class="dropdown-item rounded-3 text-danger">Đăng xuất</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-cafe">Đăng nhập</a>
                    <a href="{{ route('register') }}" class="btn btn-cafe d-none d-sm-inline-block">Đăng ký</a>
                @endauth

                <a href="{{ route('shop.index', ['sale' => 1]) }}" class="deal-btn ms-auto d-none d-md-block">🏷️ Ưu đãi hot <small>(Click)</small></a>
            </div>

            @include('partials.flash')
            @yield('content')
        </main>
    </div>

    <footer class="footer">
        <div class="row g-3">
            <div class="col-md-4"><div class="fw-bold fs-5 text-white">Tami</div>Món ngon giao tận nơi, thanh toán khi nhận hàng.</div>
            <div class="col-md-4">📍 55 Giải Phóng, Hai Bà Trưng, Hà Nội<br>📞 0900 000 000<br>✉️ hello@tami.test</div>
            <div class="col-md-4">🕘 Mở cửa 08:00 – 22:00 mỗi ngày<br>🚚 Miễn phí giao hàng cho đơn từ {{ \App\Support\Money::vnd(\App\Services\CartService::FREE_SHIPPING_FROM) }}</div>
        </div>
        <div class="text-center small mt-3 opacity-75">© {{ date('Y') }} Tami – Đồ án Laravel</div>
    </footer>
</div>

@include('partials.confirm-modal')
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/app.js') }}"></script>
@stack('scripts')
</body>
</html>

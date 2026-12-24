@if($categories->isNotEmpty())
    <div class="side-label">Danh mục</div>
@endif
@foreach($categories as $cat)
    <a href="{{ route('shop.index', ['category' => $cat->slug]) }}"
       class="side-item {{ request('category') === $cat->slug ? 'active' : '' }}">
        <span class="ico">{{ $cat->icon ?: '🍴' }}</span>{{ $cat->name }}
    </a>
@endforeach

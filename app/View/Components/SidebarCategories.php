<?php

namespace App\View\Components;

use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

class SidebarCategories extends Component
{
    public Collection $categories;

    public function __construct()
    {
        $this->categories = Category::orderBy('name')->get();
    }

    public function render(): View
    {
        return view('components.sidebar-categories');
    }
}

<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class FilterInput extends Component
{
    public string $model;

    public string $placeholder;

    public array $errors;

    public string $kbd;

    public int $debounce;

    /**
     * Create a new component instance.
     */
    public function __construct(
        string $model = 'search',
        string $placeholder = 'Filter...',
        array $errors = [],
        string $kbd = '⌘K',
        int $debounce = 300
    ) {
        $this->model = $model;
        $this->placeholder = $placeholder;
        $this->errors = $errors;
        $this->kbd = $kbd;
        $this->debounce = $debounce;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.filter-input');
    }
}

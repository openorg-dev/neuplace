<?php

namespace App\Traits\Search;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

trait WithSearchValidation
{
    protected function searchRules(): array
    {
        return [
            'search' => [
                'nullable',
                'string',
                'min:3',
                'max:100',
                'regex:/^[a-zA-Z0-9\s\-_@\.:\/]+$/',
            ],
        ];
    }

    protected function searchMessages(): array
    {
        return [
            'search.min' => 'Search must be at least 3 characters',
            'search.max' => 'Search cannot exceed 100 characters',
            'search.regex' => 'Search contains invalid characters. Only letters, numbers, spaces, and -_@.:/ are allowed.',
        ];
    }

    protected function isValidSearch(string $search): bool
    {
        if (empty(trim($search))) {
            $this->searchErrors = [];

            return true;
        }

        try {
            Validator::make(
                ['search' => $search],
                $this->searchRules(),
                $this->searchMessages()
            )->validate();

            $this->searchErrors = [];

            return true;

        } catch (ValidationException $e) {

            $this->dispatchSearchValidationError($e->errors());

            return false;
        }
    }

    /**
     * Search sanitize
     */
    protected function sanitizeSearch(string $search): string
    {
        $sanitized = preg_replace('/[^\w\s\-_@\.:\/]/', '', $search);

        return substr(trim($sanitized), 0, 100);
    }

    /**
     * Validation error dispatch
     */
    protected function dispatchSearchValidationError(array $errors): void
    {
        $firstError = collect($errors)->first()[0] ?? 'Invalid search term';

        $this->dispatch(
            'search-validation-failed',
            message: $firstError,
            errors: $errors
        );

        $this->searchErrors = $errors;

        \Log::warning('Search validation failed', [
            'errors' => $errors,
            'search' => $this->search ?? null,
        ]);
    }

    public function updatingSearch($value): void
    {
        \Log::debug('updatingSearch triggered', ['value' => $value]);

        if (empty(trim($value))) {
            $this->searchErrors = [];
            $this->resetPageIfExists();

            return;
        }

        // sanitize
        $sanitized = $this->sanitizeSearch($value);

        // validate
        if (! $this->isValidSearch($sanitized)) {
            $this->search = '';

            return;
        }

        if ($sanitized !== $value) {
            $this->search = $sanitized;

            return;
        }

        $this->resetPageIfExists();
    }

    public function updatedSearch($value): void
    {
        \Log::debug('updatedSearch triggered', [
            'value' => $value,
            'current_search' => $this->search,
        ]);

        if (empty(trim($value)) || $this->isValidSearch($value)) {

            $this->loadInitialUpdates();

            $this->dispatch(
                'search-updated',
                search: $this->search
            );
        }
    }

    /**
     * Safe fallback in case the host component does not use pagination.
     */
    protected function resetPageIfExists(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }
}

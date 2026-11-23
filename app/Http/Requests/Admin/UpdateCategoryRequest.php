<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rules\Unique;

/** Edit a category in the Accomplishment database (Admin → Categories). */
class UpdateCategoryRequest extends StoreCategoryRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('category'));
    }

    protected function uniqueName(): Unique
    {
        return parent::uniqueName()->ignore($this->route('category')->id);
    }
}

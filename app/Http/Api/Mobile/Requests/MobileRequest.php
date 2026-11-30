<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Dasar formulir API mobile. Galat validasinya dijawab 422 VALIDATION_FAILED oleh ApiExceptions, dengan nama isian dari
 * lang/{id,en}/mobile.php dalam bahasa Accept-Language.
 */
abstract class MobileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        /** @var array<string, string> $attributes */
        $attributes = (array) trans('mobile.attributes');

        return $attributes;
    }
}

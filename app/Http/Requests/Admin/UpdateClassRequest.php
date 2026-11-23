<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $classId = $this->route('class') ?? $this->route('id');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('classes', 'slug')->ignore($classId),
            ],
            'stage_id' => ['required', 'integer', 'exists:stages,id'],
            'description' => ['nullable', 'string'],
            'whatsapp_group_url' => ['nullable', 'string', 'max:500', 'url'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
            'order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'allow_subjects_purchase' => ['nullable', 'boolean'],
            'free_join_auto_approve' => ['nullable', 'boolean'],
            'show_price' => ['nullable', 'boolean'],
            'use_custom_price_label' => ['nullable', 'boolean'],
            'custom_price_label' => ['nullable', 'string', 'max:100'],
            'features' => ['nullable', 'array', 'max:10'],
            'features.*' => ['nullable', 'string', 'max:255'],
            'subscription_ends_at' => [
                'nullable',
                'date',
                // تاريخ في الماضي يجعل مهمة classes:expire-subscriptions ترفض كل طلاب الصف خلال ساعة.
                // نسمح فقط بإبقاء التاريخ الحالي كما هو (حتى لا يمنع حفظ صف انتهى تاريخه سابقاً).
                function (string $attribute, mixed $value, \Closure $fail) use ($classId) {
                    try {
                        $newDate = \Carbon\Carbon::parse($value)->startOfDay();
                    } catch (\Throwable) {
                        return;
                    }

                    if (! $newDate->lt(today())) {
                        return;
                    }

                    $currentEnd = \App\Models\SchoolClass::query()->whereKey($classId)->value('subscription_ends_at');
                    if ($currentEnd && \Carbon\Carbon::parse($currentEnd)->isSameDay($newDate)) {
                        return;
                    }

                    $fail('لا يمكن تعيين تاريخ نهاية اشتراك الصف في الماضي، لأن ذلك يرفض جميع طلاب الصف تلقائياً.');
                },
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'حقل اسم الصف مطلوب.',
            'name.max' => 'يجب ألا يزيد طول اسم الصف عن 255 حرفاً.',
            'slug.unique' => 'هذا الرابط الدائم مستخدم من قبل، يرجى اختيار رابط آخر.',
            'stage_id.required' => 'يجب اختيار المرحلة التي يتبع لها الصف.',
            'stage_id.exists' => 'المرحلة المختارة غير صحيحة.',
            'image.image' => 'يجب أن يكون الملف صورة صالحة.',
            'image.mimes' => 'يُسمح فقط بالصور من نوع: jpeg, png, jpg, gif, webp.',
            'image.max' => 'يجب ألا يتجاوز حجم الصورة 2 ميجابايت.',
            'order.integer' => 'حقل الترتيب يجب أن يكون رقماً صحيحاً.',
            'order.min' => 'حقل الترتيب يجب أن يكون صفراً أو أكبر.',
        ];
    }
}

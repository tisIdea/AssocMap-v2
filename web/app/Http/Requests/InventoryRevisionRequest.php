<?php

namespace App\Http\Requests;

use App\Models\InventoryAction;
use Illuminate\Foundation\Http\FormRequest;

final class InventoryRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can($this->action()->ability(), $this->route('project'));
    }

    public function action(): InventoryAction
    {
        return InventoryAction::tryFrom($this->route('action')) ?? abort(404);
    }

    public function rules(): array
    {
        $action = $this->action();
        $text = ['string', 'max:2000', 'not_regex:/\x00/'];

        return [
            'operation_key' => ['required', 'uuid'],
            'quantity' => [$action->needsQuantity() ? 'required' : 'prohibited', 'numeric', 'min:0.001', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,3})?\z/'],
            'reason' => [$action === InventoryAction::Verify ? 'prohibited' : 'required', ...$text],
            'fallback_reason' => [$action->ability() === 'reviewExcess' ? 'prohibited' : 'nullable', ...$text],
        ];
    }
}

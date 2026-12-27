<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceCorrectionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['reason' => 'required|string|max:500'] + ($this->routeIs('member.meetings.correction') ?
            ['application_id' => 'required|uuid', 'present' => 'required|boolean', 'latest' => 'nullable|uuid'] :
            ['decision' => 'required|in:approved,declined,reviewed']);
    }
}

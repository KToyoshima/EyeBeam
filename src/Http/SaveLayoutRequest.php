<?php

namespace EyeBeam\Http;

use Illuminate\Foundation\Http\FormRequest;

class SaveLayoutRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'cardPositions' => ['present', 'array'],
            'cardPositions.*' => ['array:x,y'],
            'cardPositions.*.x' => ['required', 'numeric'],
            'cardPositions.*.y' => ['required', 'numeric'],
            'groups' => ['present', 'list'],
            'groups.*.id' => ['required', 'string', 'max:100'],
            'groups.*.name' => ['required', 'string', 'max:100'],
            'groups.*.colorName' => ['required', 'string', 'max:20'],
            'groups.*.isCollapsed' => ['required', 'boolean'],
            'groups.*.cardIds' => ['present', 'list'],
            'groups.*.cardIds.*' => ['string', 'max:500'],
            'highlights' => ['present', 'list'],
            'highlights.*.id' => ['required', 'string', 'max:100'],
            'highlights.*.name' => ['required', 'string', 'max:100'],
            'highlights.*.cardIds' => ['present', 'list'],
            'highlights.*.cardIds.*' => ['string', 'max:500'],
            'showsOnlyKeyColumns' => ['required', 'boolean'],
        ];
    }
}

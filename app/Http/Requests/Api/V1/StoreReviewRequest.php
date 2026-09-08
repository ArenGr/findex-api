<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReviewRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return [
            'rating' => ['required', 'integer', 'between:1,5'],

            // A minimum length, because a review is meant to tell somebody
            // something. "ok" is a rating, not a review.
            'comment' => ['required', 'string', 'min:10', 'max:2000'],

            // Required for a guest, who has no account name to attribute this
            // to. Ignored for a signed-in user, whose account supplies it.
            'guest_name' => [
                Rule::requiredIf(fn () => $this->user() === null),
                'nullable', 'string', 'min:2', 'max:60',
            ],

            // Must be a branch of this organization. Without the scope, any
            // branch id in the database would be accepted and a review of one
            // bank could name another bank's office.
            'branch_id' => [
                'nullable', 'integer',
                Rule::exists('branches', 'id')->where('organization_id', $organization->id),
            ],

            /*
             * Honeypot. A real client never sends this; a bot filling every
             * field it can see does. Validated as "must be empty" rather than
             * checked in the controller so it cannot be forgotten, and named
             * after something a form would plausibly contain.
             */
            'company' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return ['guest_name' => 'name'];
    }

    public function messages(): array
    {
        return [
            'comment.min' => 'Tell people a little more - at least :min characters.',
            'company.prohibited' => 'This submission could not be accepted.',
        ];
    }
}

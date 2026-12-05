<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'name'                  => $this->name,
            'email'                 => $this->email,
            'phone'                 => $this->phone,
            'country'               => $this->country,
            'email_verified'        => ! is_null($this->email_verified_at),
            'onboarding_completed'  => $this->onboarding_completed,
            'roles'                 => $this->getRoleNames(),
            'created_at'            => $this->created_at?->toISOString(),
            'candidate_profile'     => $this->whenLoaded('candidateProfile', function () {
                $profile = $this->candidateProfile;
                return $profile ? [
                    'profession_id'           => $profile->profession_id,
                    'specialty_id'            => $profile->specialty_id,
                    'profession'              => $profile->profession ? ['id' => $profile->profession->id, 'name' => $profile->profession->name] : null,
                    'specialty'               => $profile->specialty  ? ['id' => $profile->specialty->id,  'name' => $profile->specialty->name]  : null,
                    'current_country'         => $profile->current_country,
                    'job_location_preference' => $profile->job_location_preference,
                    'registration_ip'         => $profile->registration_ip,
                    'experience_years'        => $profile->experience_years,
                    'nhs_band_preference'     => $profile->nhs_band_preference,
                    'sponsorship_required'    => $profile->sponsorship_required,
                    'onboarding_completed_at' => $profile->onboarding_completed_at?->toISOString(),
                ] : null;
            }),
        ];
    }
}

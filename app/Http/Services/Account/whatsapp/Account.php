<?php

namespace App\Http\Services\Account\whatsapp;

use App\Traits\AccountManager;
use App\Enums\AccountType;
use App\Enums\ConnectionType;
use App\Enums\StatusEnum;
use App\Models\Core\File;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;


class Account
{

    use AccountManager;


    const BASE_URL = 'https://graph.facebook.com';
    const MEDIUM = 'whatsapp';
    const API_VERSION = 'v22.0';


    /**
     * Connect WhatsApp Business account
     *
     * @param MediaPlatform $platform
     * @param array $request
     * @param string $guard
     * @return array
     */
    public function whatsapp(MediaPlatform $platform, array $request, string $guard = 'web'): array
    {

        $businessName    = Arr::get($request, 'business_name');
        $phoneId         = Arr::get($request, 'phone_id');
        $phoneNumber     = Arr::get($request, 'phone_number');
        $accessToken     = Arr::get($request, 'access_token');
        $wabaId          = Arr::get($request, 'waba_id');
        $displayName     = Arr::get($request, 'display_name', $businessName);

        $response = response_status(translate('WhatsApp account connection request submitted for admin review'));

        try {

            // Upload company registration document
            $registrationPath = null;
            if (! empty($request['company_registration']) && $request['company_registration'] instanceof \Illuminate\Http\UploadedFile) {
                $registrationPath = $request['company_registration']->store('company-registrations', 'public');
            }

            // Validate phone_id against Meta Graph API if access_token provided
            if ($accessToken) {
                $phoneResponse = Http::withToken($accessToken)
                    ->timeout(30)
                    ->get(self::BASE_URL . '/' . self::API_VERSION . '/' . $phoneId);

                if (! $phoneResponse->successful()) {
                    return response_status(
                        $phoneResponse->json('error.message', 'Invalid WhatsApp phone_id or access_token'),
                        'error'
                    );
                }

                $phoneData = $phoneResponse->json();
                $displayName = $displayName ?? $phoneData['verified_name'] ?? $phoneData['display_phone_number'] ?? 'WhatsApp Business';
                $phoneNumber = $phoneNumber ?? $phoneData['display_phone_number'] ?? null;
            }

            $accountInfo = [
                'id'                 => $phoneId,
                'account_id'         => $phoneId,
                'name'               => $businessName ?? $displayName,
                'avatar'             => null,
                'email'              => null,
                'token'              => $accessToken,
                'phone_id'           => $phoneId,
                'phone_number'       => $phoneNumber,
                'waba_id'            => $wabaId,
                'business_name'      => $businessName,
                'business_number'    => $phoneNumber,
                'display_name'       => $displayName,
                'company_registration_path' => $registrationPath,
                'access_token_expire_at' => now()->addDays(60),
                'refresh_token'      => null,
                'refresh_token_expire_at' => null,
                'verification_status' => 'pending',
                'is_connected'       => false,
                'meta_response'      => $phoneData ?? null,
            ];

            $this->saveAccount(
                $guard,
                $platform,
                $accountInfo,
                AccountType::PROFILE->value,
                ConnectionType::UNOFFICIAL->value
            );

        } catch (\Exception $ex) {
            Log::error('WhatsApp social account connection failed', [
                'phone_id' => $phoneId,
                'error' => $ex->getMessage(),
            ]);
            $response = response_status(strip_tags($ex->getMessage()), 'error');
        }

        return $response;

    }


    public function accountDetails(SocialAccount $account): array
    {

        try {

            $accessToken = $account->account_information['token'] ?? null;
            $phoneId     = $account->account_information['phone_id'] ?? null;

            if (! $accessToken || ! $phoneId) {
                return [
                    'status'  => false,
                    'message' => translate('Missing WhatsApp credentials'),
                ];
            }

            $response = Http::withToken($accessToken)
                ->timeout(30)
                ->get(self::BASE_URL . '/' . self::API_VERSION . '/' . $phoneId);

            if (! $response->successful()) {
                $this->disConnectAccount($account);
                return [
                    'status'  => false,
                    'message' => $response->json('error.message', 'WhatsApp connection expired'),
                ];
            }

            $phoneData = $response->json();

            return [
                'status'  => true,
                'response' => [
                    'display_phone_number' => $phoneData['display_phone_number'] ?? null,
                    'verified_name'        => $phoneData['verified_name'] ?? null,
                    'quality_rating'       => $phoneData['quality_rating'] ?? null,
                    'code_verification_status' => $phoneData['code_verification_status'] ?? null,
                ],
                'meta_response' => $phoneData,
            ];

        } catch (\Exception $ex) {
            return [
                'status'  => false,
                'message' => strip_tags($ex->getMessage()),
            ];
        }

    }


    /**
     * Send a WhatsApp message (for social posting)
     *
     * @param \App\Models\SocialPost $post
     * @return array
     */
    public function send(SocialPost $post): array
    {

        try {

            $account = $post->account;

            $accessToken = $account->account_information['token'] ?? null;
            $phoneId     = $account->account_information['phone_id'] ?? null;

            if (! $accessToken || ! $phoneId) {
                return [
                    'status'  => false,
                    'message' => translate('WhatsApp account not connected'),
                    'url'     => null,
                ];
            }

            $to = $post->recipient_phone ?? null;
            if (! $to) {
                return [
                    'status'  => false,
                    'message' => translate('No recipient phone number specified'),
                    'url'     => null,
                ];
            }

            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $this->normalizePhone($to),
                'type' => 'text',
                'text' => ['body' => $post->content ?? ''],
            ];

            $response = Http::withToken($accessToken)
                ->timeout(30)
                ->post(self::BASE_URL . '/' . self::API_VERSION . '/' . $phoneId . '/messages', $payload);

            if (! $response->successful()) {
                return [
                    'status'  => false,
                    'message' => $response->json('error.message', 'Failed to send WhatsApp message'),
                    'url'     => null,
                ];
            }

            $json = $response->json();
            $messageId = $json['messages'][0]['id'] ?? null;

            return [
                'status'   => true,
                'message'  => translate('Message sent successfully'),
                'url'      => $messageId ? 'https://wa.me/' . $to : null,
                'response' => $json,
            ];

        } catch (\Exception $ex) {
            return [
                'status'  => false,
                'message' => strip_tags($ex->getMessage()),
                'url'     => null,
            ];
        }

    }


    protected function normalizePhone(string $phone): string
    {

        $phone = preg_replace('/[^0-9+]/', '', $phone);

        if (str_starts_with($phone, '+')) {
            return $phone;
        }

        if (str_starts_with($phone, '00')) {
            return '+' . substr($phone, 2);
        }

        if (strlen($phone) === 10) {
            return '+1' . $phone;
        }

        return '+' . $phone;

    }

}

<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 Nomba
 *
 * This source file is subject to the MIT license that is bundled with this
 * source code in the LICENSE file.
 *
 * @package Nomba\SDK
 * @author Nomba <support@nomba.com>
 * @license MIT
 * @version 1.0.0 x-release-please-version
 * @link https://developer.nomba.com
 * @since 1.0.0
 * @category Nomba
 * @copyright 2026 Nomba
 */

namespace Nomba\Charge\V1;

use Nomba\Nomba;
use Nomba\NombaException;
use Nomba\Util;

/**
 * The Charge API: build your own checkout on top of an order created with $nomba->checkout->createOrder().
 * Flow: getOrder, submitCardDetails, submitCardOtp, then fetchTransactionDetails.
 * Sandbox variants of these endpoints are not documented, so they always use /v1/checkout.
 *
 * @see https://developer.nomba.com/docs/api-reference/charge
 */
final class Charge
{
    public function __construct(private readonly Nomba $client)
    {
    }

    /**
     * GET /v1/checkout/order/{orderReference}. Returns order, hasSavedCards and base64EncodedRsaPublicKey.
     *
     * @throws NombaException $orderReference does not match an order, or the call failed.
     */
    public function getOrder(string $orderReference): ?array
    {
        return $this->client->request('GET', '/v1/checkout/order/' . Util::pathId($orderReference));
    }

    /**
     * POST /v1/checkout/checkout-card-detail. The result's responseCode is "00" completed, "T0" an OTP was
     * sent and must be submitted next, "SO" 3D Secure is required (see secureAuthenticationData).
     *
     * @param array{cardDetails?: string|array{cardCVV: int|string, cardExpiryMonth: int|string, cardExpiryYear: int|string, cardNumber: string, cardPin: int|string}, key?: string, orderReference?: string, saveCard?: bool, deviceInformation?: array} $params
     *        cardDetails as an array is JSON-encoded, as the docs ask for "Stringified card details"; pass a
     *        string when it is already prepared (e.g. encrypted). The SDK does not encrypt. Use strings for
     *        values with leading zeros.
     * @return array|null the card submission result, including responseCode
     * @throws NombaException the card details are invalid, or the call failed.
     */
    public function submitCardDetails(array $params, ?string $idempotencyKey = null): ?array
    {
        if (is_array($params['cardDetails'] ?? null)) {
            $params['cardDetails'] = json_encode($params['cardDetails'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        return $this->client->request('POST', '/v1/checkout/checkout-card-detail', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/checkout-card-otp
     *
     * @param array{otp: string, orderReference: string, transactionId: string} $params
     * @throws NombaException the OTP is wrong or expired, or the call failed.
     */
    public function submitCardOtp(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/checkout-card-otp', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/resend-otp. Resends the payment OTP to the customer's phone.
     *
     * @throws NombaException $orderReference does not match an order awaiting an OTP, or the call failed.
     */
    public function resendOtp(string $orderReference, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/resend-otp', body: ['orderReference' => $orderReference], idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/confirm-transaction-receipt. The status after the OTP is submitted or a transfer is made.
     *
     * @throws NombaException $orderReference does not match an order, or the call failed.
     */
    public function fetchTransactionDetails(string $orderReference): ?array
    {
        return $this->client->request('POST', '/v1/checkout/confirm-transaction-receipt', body: ['orderReference' => $orderReference]);
    }

    /**
     * GET /v1/checkout/get-checkout-kta/{orderReference}. A Flash account number the customer can pay by transfer.
     *
     * @throws NombaException $orderReference does not match an order, or the call failed.
     */
    public function fetchFlashAccount(string $orderReference): ?array
    {
        return $this->client->request('GET', '/v1/checkout/get-checkout-kta/' . Util::pathId($orderReference));
    }

    /**
     * POST /v1/checkout/transaction/cancel. Cancels an incomplete checkout transaction.
     *
     * @param array{transactionId: string, forceCancel: bool} $params
     * @throws NombaException the transaction cannot be cancelled (e.g. already completed), or the call failed.
     */
    public function cancelTransaction(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/transaction/cancel', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/user-card/saved-card/auth. Sends an OTP; use when getOrder says the user has saved cards.
     *
     * @throws NombaException $orderReference does not match an order, or the call failed.
     */
    public function requestSavedCardsOtp(string $orderReference, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/user-card/saved-card/auth', body: ['orderReference' => $orderReference], idempotencyKey: $idempotencyKey);
    }

    /**
     * GET /v1/checkout/user-card/{orderReference}. Needs the OTP from requestSavedCardsOtp. Returns tokenizedCardData.
     *
     * @throws NombaException the OTP is wrong or expired, or the call failed.
     */
    public function getSavedCards(string $orderReference, string $otp): ?array
    {
        return $this->client->request('GET', '/v1/checkout/user-card/' . Util::pathId($orderReference), query: ['otp' => $otp]);
    }

    /**
     * POST /v1/checkout/user-card/auth. Sends an OTP before saving a card; call after a successful payment.
     *
     * @param array{orderReference: string, phoneNumber: string} $params
     * @throws NombaException $orderReference does not match a paid order, or the call failed.
     */
    public function requestSaveCardOtp(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/user-card/auth', body: $params, idempotencyKey: $idempotencyKey);
    }

    /**
     * POST /v1/checkout/user-card. Submits the OTP, which saves the card for later use.
     *
     * @param array{orderReference: string, phoneNumber: string, otp: string} $params
     * @throws NombaException the OTP is wrong or expired, or the call failed.
     */
    public function submitSaveCardOtp(array $params, ?string $idempotencyKey = null): ?array
    {
        return $this->client->request('POST', '/v1/checkout/user-card', body: $params, idempotencyKey: $idempotencyKey);
    }
}

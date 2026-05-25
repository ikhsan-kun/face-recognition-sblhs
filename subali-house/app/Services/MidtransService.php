<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransService
{
    private string $merchantId;
    private string $clientKey;
    private string $serverKey;
    private bool $isProduction;
    private string $baseUrl;

    public function __construct()
    {
        $this->merchantId = config('services.midtrans.merchant_id', '');
        $this->clientKey = config('services.midtrans.client_key');
        $this->serverKey = config('services.midtrans.server_key');
        $this->isProduction = config('services.midtrans.is_production', false);
        $this->baseUrl = $this->isProduction
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    /**
     * Create Snap Token for payment
     */
    public function createSnapToken(Booking $booking): array
    {
        try {
            $orderId = 'SBH-' . Str::upper(Str::random(10));

            // Update booking with Midtrans order ID
            $booking->midtrans_order_id = $orderId;
            $booking->save();

            $transactionDetails = [
                'order_id' => $orderId,
                'gross_amount' => (int) $booking->total_amount,
            ];

            $customerDetails = [
                'first_name' => $booking->tenant->name,
                'email' => $booking->tenant->email,
                'phone' => $booking->tenant->phone,
            ];

            $itemDetails = [
                [
                    'id' => 'ROOM-' . $booking->room_id,
                    'price' => (int) $booking->room->price,
                    'quantity' => $booking->duration_months,
                    'name' => 'Kost ' . $booking->room->room_number . ' (' . $booking->duration_months . ' bulan)',
                ],
            ];

            $payloads = [
                'transaction_details' => $transactionDetails,
                'customer_details' => $customerDetails,
                'item_details' => $itemDetails,
            ];

            // Snap API menggunakan base URL yang berbeda dari Core API
            $snapBaseUrl = $this->isProduction
                ? 'https://app.midtrans.com'
                : 'https://app.sandbox.midtrans.com';

            $client = new \GuzzleHttp\Client(['base_uri' => $snapBaseUrl, 'timeout' => 30]);

            $snapResponse = $client->post('/snap/v1/transactions', [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'Authorization' => 'Basic ' . base64_encode($this->serverKey . ':'),
                ],
                'json' => $payloads,
            ]);

            $response = json_decode($snapResponse->getBody()->getContents(), true);

            if (isset($response['token'])) {
                return [
                    'success' => true,
                    'token' => $response['token'],
                    'order_id' => $orderId,
                    'redirect_url' => $this->isProduction
                        ? "https://app.midtrans.com/snap/v2/vtweb/{$response['token']}"
                        : "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$response['token']}",
                ];
            }

            return [
                'success' => false,
                'message' => 'Failed to create Snap token',
                'response' => $response,
            ];
        } catch (\Exception $e) {
            Log::error('Midtrans create Snap token error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error creating Snap token: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Create Gopay/OVO/e-Wallet charge
     */
    public function createEWalletCharge(Booking $booking, string $eWalletType): array
    {
        try {
            $orderId = 'SBH-' . Str::upper(Str::random(10));

            $booking->midtrans_order_id = $orderId;
            $booking->save();

            $payloads = [
                'payment_type' => $eWalletType,
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => (int) $booking->total_amount,
                ],
                'ewallet' => [
                    'save_token_id_at' => 'customer',
                ],
            ];

            $response = $this->sendRequest('/v1/charge', $payloads);

            return [
                'success' => in_array($response['status_code'] ?? '', ['201', '200']),
                'response' => $response,
                'order_id' => $orderId,
            ];
        } catch (\Exception $e) {
            Log::error('Midtrans e-wallet charge error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error creating e-wallet charge: ' . $e->getMessage(),
            ];
        }
    }

    public function getTransactionStatus(string $orderId): array
    {
        try {
            $response = $this->sendRequest("/v1/transactions/{$orderId}/status", [], 'GET');

            return [
                'success' => true,
                'status' => $response['transaction_status'] ?? null,
                'payment_type' => $response['payment_type'] ?? null,
                'response' => $response,
            ];
        } catch (\Exception $e) {
            Log::error('Midtrans get transaction status error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error getting transaction status: ' . $e->getMessage(),
            ];
        }
    }

    public function processNotification(array $notification): array
    {
        try {
            $orderId = $notification['order_id'] ?? null;
            $transactionStatus = $notification['transaction_status'] ?? null;
            $paymentType = $notification['payment_type'] ?? null;
            $transactionId = $notification['transaction_id'] ?? null;

            $booking = Booking::where('midtrans_order_id', $orderId)->first();

            if (!$booking) {
                return [
                    'success' => false,
                    'message' => 'Booking not found',
                ];
            }

            switch ($transactionStatus) {
                case 'settlement':
                case 'capture':
                    $booking->payment_status = Booking::PAYMENT_PAID;
                    $booking->payment_date = now();
                    $booking->midtrans_payment_type = $paymentType;
                    $booking->midtrans_transaction_id = $transactionId;
                    $booking->save();

                    // Create payment record
                    Payment::create([
                        'booking_id' => $booking->id,
                        'amount' => $booking->total_amount,
                        'payment_method' => $paymentType,
                        'payment_status' => Payment::STATUS_SUCCESS,
                        'transaction_id' => $transactionId,
                        'midtrans_response' => $notification,
                        'paid_at' => now(),
                    ]);

                    // Update room status
                    $booking->room->status = Room::STATUS_OCCUPIED;
                    $booking->room->save();

                    // Aktifkan tenant & booking
                    $booking->status = 'active';
                    $booking->save();

                    $booking->tenant->status = Tenant::STATUS_ACTIVE;
                    $booking->tenant->save();

                    return [
                        'success' => true,
                        'message' => 'Payment confirmed',
                        'booking_id' => $booking->id,
                    ];

                case 'pending':
                    $booking->payment_status = Booking::PAYMENT_PENDING;
                    $booking->midtrans_payment_type = $paymentType;
                    $booking->save();

                    return [
                        'success' => true,
                        'message' => 'Payment pending',
                        'booking_id' => $booking->id,
                    ];

                case 'expire':
                    $booking->payment_status = Booking::PAYMENT_EXPIRED;
                    $booking->save();

                    return [
                        'success' => true,
                        'message' => 'Payment expired',
                        'booking_id' => $booking->id,
                    ];

                case 'cancel':
                case 'deny':
                    $booking->payment_status = Booking::PAYMENT_CANCELLED;
                    $booking->save();

                    return [
                        'success' => true,
                        'message' => 'Payment cancelled',
                        'booking_id' => $booking->id,
                    ];

                case 'refund':
                case 'partial_refund':
                    $booking->payment_status = Booking::PAYMENT_PENDING;
                    $booking->save();

                    // Create refund record
                    Payment::create([
                        'booking_id' => $booking->id,
                        'amount' => $booking->total_amount,
                        'payment_method' => $paymentType,
                        'payment_status' => Payment::STATUS_REFUNDED,
                        'transaction_id' => $transactionId,
                        'midtrans_response' => $notification,
                    ]);

                    return [
                        'success' => true,
                        'message' => 'Payment refunded',
                        'booking_id' => $booking->id,
                    ];

                default:
                    return [
                        'success' => true,
                        'message' => 'Unknown transaction status: ' . $transactionStatus,
                        'booking_id' => $booking->id,
                    ];
            }
        } catch (\Exception $e) {
            Log::error('Midtrans notification processing error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error processing notification: ' . $e->getMessage(),
            ];
        }
    }

    public function refund(string $orderId, ?int $amount = null): array
    {
        try {
            $payloads = [];

            if ($amount) {
                $payloads['refund_amount'] = $amount;
            }

            $response = $this->sendRequest("/v1/transactions/{$orderId}/refund", $payloads);

            return [
                'success' => in_array($response['status_code'] ?? '', ['200', '201']),
                'response' => $response,
            ];
        } catch (\Exception $e) {
            Log::error('Midtrans refund error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error processing refund: ' . $e->getMessage(),
            ];
        }
    }

    private function sendRequest(string $endpoint, array $payloads = [], string $method = 'POST'): array
    {
        $client = new \GuzzleHttp\Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 30,
        ]);

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Basic ' . base64_encode($this->serverKey . ':'),
        ];

        try {
            if ($method === 'POST') {
                $response = $client->post($endpoint, [
                    'headers' => $headers,
                    'json' => $payloads,
                ]);
            } else {
                $response = $client->get($endpoint, [
                    'headers' => $headers,
                ]);
            }

            return json_decode($response->getBody()->getContents(), true);
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $response = $e->getResponse();
            $body = json_decode($response->getBody()->getContents(), true);
            Log::error('Midtrans API Client Error: ' . json_encode($body));
            return [
                'error' => true,
                'message' => $body['status_message'] ?? 'Client error',
                'status_code' => $response->getStatusCode(),
            ];
        } catch (\GuzzleHttp\Exception\ServerException $e) {
            Log::error('Midtrans API Server Error: ' . $e->getMessage());
            return [
                'error' => true,
                'message' => 'Server error from Midtrans',
                'status_code' => $e->getResponse()->getStatusCode(),
            ];
        }
    }

    public function getClientKey(): string
    {
        return $this->clientKey;
    }

    public function isProduction(): bool
    {
        return $this->isProduction;
    }

    public function getAvailableEWallets(): array
    {
        return [
            [
                'code' => 'gopay',
                'name' => 'GoPay',
                'icon' => 'gopay.png',
                'color' => '#00AA18',
            ],
            [
                'code' => 'shopeepay',
                'name' => 'ShopeePay',
                'icon' => 'shopeepay.png',
                'color' => '#EE4D2D',
            ],
            [
                'code' => 'dana',
                'name' => 'DANA',
                'icon' => 'dana.png',
                'color' => '#1185E0',
            ],
            [
                'code' => 'ovo',
                'name' => 'OVO',
                'icon' => 'ovo.png',
                'color' => '#50007C',
            ],
            [
                'code' => 'linkaja',
                'name' => 'LinkAja',
                'icon' => 'linkaja.png',
                'color' => '#DB0008',
            ],
        ];
    }

    public function createSnapRedirectUrl(string $token): string
    {
        if ($this->isProduction) {
            return "https://app.midtrans.com/snap/v2/vtweb/{$token}";
        }
        return "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$token}";
    }
}
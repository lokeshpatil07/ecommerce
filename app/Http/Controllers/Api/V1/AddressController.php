<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class AddressController extends Controller
{
    /**
     * Auto-heal: Ensure addresses table exists in MySQL database.
     */
    public static function ensureTableExists(): void
    {
        try {
            DB::statement("
                CREATE TABLE IF NOT EXISTS `addresses` (
                  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                  `public_id` varchar(50) NOT NULL,
                  `user_id` bigint unsigned NOT NULL,
                  `type` varchar(20) NOT NULL DEFAULT 'home',
                  `full_name` varchar(150) NOT NULL,
                  `phone` varchar(30) NOT NULL,
                  `alternate_phone` varchar(30) DEFAULT NULL,
                  `email` varchar(150) DEFAULT NULL,
                  `address_line1` varchar(255) NOT NULL,
                  `address_line2` varchar(255) DEFAULT NULL,
                  `landmark` varchar(150) DEFAULT NULL,
                  `city` varchar(100) NOT NULL,
                  `state` varchar(100) NOT NULL,
                  `pincode` varchar(10) NOT NULL,
                  `country` varchar(50) NOT NULL DEFAULT 'India',
                  `is_default` tinyint(1) NOT NULL DEFAULT '0',
                  `created_at` timestamp NULL DEFAULT NULL,
                  `updated_at` timestamp NULL DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `addresses_public_id_unique` (`public_id`),
                  KEY `addresses_user_id_is_default_index` (`user_id`,`is_default`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
        } catch (\Throwable $e) {
            Log::warning('Auto-creation of addresses table failed: ' . $e->getMessage());
        }
    }

    /**
     * Execute callback with auto-healing if table is missing.
     */
    protected function executeWithAutoHealing(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Illuminate\Database\QueryException $e) {
            if (
                str_contains($e->getMessage(), '1146') ||
                str_contains($e->getMessage(), "doesn't exist") ||
                str_contains($e->getMessage(), 'no such table')
            ) {
                self::ensureTableExists();
                return $callback();
            }
            throw $e;
        }
    }

    /**
     * Resolve authenticated user.
     */
    protected function resolveUser(Request $request): ?User
    {
        return $request->user('sanctum') ?? $request->user();
    }

    /**
     * List all saved addresses for the authenticated customer.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);

        if (!$user) {
            return ApiResponse::error('UNAUTHENTICATED', 'You must be logged in to view saved addresses.', 401);
        }

        return $this->executeWithAutoHealing(function () use ($user, $request) {
            $query = Address::query();

            // Non-admin customers see only their own addresses
            if (!$user->isAdmin()) {
                $query->where('user_id', $user->id);
            } elseif ($request->has('userId') || $request->has('user_id')) {
                $targetId = $request->input('userId') ?: $request->input('user_id');
                $query->where('user_id', $targetId);
            }

            $addresses = $query->orderByDesc('is_default')
                ->orderByDesc('created_at')
                ->get();

            return ApiResponse::success(
                $addresses->map(fn (Address $addr) => $this->transformAddress($addr))->values()->toArray()
            );
        });
    }

    /**
     * Save a new address to the customer's address book.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateAddress($request);
        $data = $this->extractAttributes($validated);
        $user = $this->resolveUser($request);

        if (!$user) {
            return ApiResponse::error(
                'UNAUTHENTICATED',
                'You must be logged in to save an address to your address book.',
                401
            );
        }

        return $this->executeWithAutoHealing(function () use ($user, $data) {
            return DB::transaction(function () use ($user, $data) {
                $hasExisting = Address::where('user_id', $user->id)->exists();

                // First address is automatically set as default
                if (!$hasExisting) {
                    $data['is_default'] = true;
                } elseif (!empty($data['is_default'])) {
                    // If this is set as default, clear default flag on all other addresses
                    Address::where('user_id', $user->id)->update(['is_default' => false]);
                } else {
                    $data['is_default'] = false;
                }

                $address = Address::create(array_merge($data, [
                    'user_id' => $user->id,
                ]));

                return ApiResponse::success($this->transformAddress($address), 201);
            });
        });
    }

    /**
     * Retrieve a single saved address by ID.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $user = $this->resolveUser($request);

        if (!$user) {
            return ApiResponse::error('UNAUTHENTICATED', 'You must be logged in to access saved addresses.', 401);
        }

        return $this->executeWithAutoHealing(function () use ($user, $id) {
            $address = $this->findCustomerAddress($user, $id);

            if (!$address) {
                return ApiResponse::error('ADDRESS_NOT_FOUND', 'Address not found or does not belong to your account.', 404);
            }

            return ApiResponse::success($this->transformAddress($address));
        });
    }

    /**
     * Update an existing address in the customer's address book.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $this->validateAddress($request, true);
        $data = $this->extractAttributes($validated);
        $user = $this->resolveUser($request);

        if (!$user) {
            return ApiResponse::error('UNAUTHENTICATED', 'You must be logged in to update saved addresses.', 401);
        }

        return $this->executeWithAutoHealing(function () use ($user, $id, $data) {
            $address = $this->findCustomerAddress($user, $id);

            if (!$address) {
                return ApiResponse::error('ADDRESS_NOT_FOUND', 'Address not found or does not belong to your account.', 404);
            }

            return DB::transaction(function () use ($address, $data) {
                $targetUserId = $address->user_id;

                if (!empty($data['is_default'])) {
                    Address::where('user_id', $targetUserId)
                        ->where('id', '!=', $address->id)
                        ->update(['is_default' => false]);
                }

                $address->update($data);

                return ApiResponse::success($this->transformAddress($address->fresh()));
            });
        });
    }

    /**
     * Delete an address from the customer's address book.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $this->resolveUser($request);

        if (!$user) {
            return ApiResponse::error('UNAUTHENTICATED', 'You must be logged in to delete saved addresses.', 401);
        }

        return $this->executeWithAutoHealing(function () use ($user, $id) {
            $address = $this->findCustomerAddress($user, $id);

            if (!$address) {
                return ApiResponse::error('ADDRESS_NOT_FOUND', 'Address not found or does not belong to your account.', 404);
            }

            DB::transaction(function () use ($address) {
                $targetUserId = $address->user_id;
                $wasDefault = $address->is_default;
                $address->delete();

                // If the deleted address was the default, promote the latest remaining address to default
                if ($wasDefault) {
                    $latest = Address::where('user_id', $targetUserId)->latest()->first();
                    if ($latest) {
                        $latest->update(['is_default' => true]);
                    }
                }
            });

            return ApiResponse::success([
                'message' => 'Address deleted successfully.',
            ]);
        });
    }

    /**
     * Set a specific address as the default address.
     */
    public function setDefault(Request $request, string $id): JsonResponse
    {
        $user = $this->resolveUser($request);

        if (!$user) {
            return ApiResponse::error('UNAUTHENTICATED', 'You must be logged in to set a default address.', 401);
        }

        return $this->executeWithAutoHealing(function () use ($user, $id) {
            $address = $this->findCustomerAddress($user, $id);

            if (!$address) {
                return ApiResponse::error('ADDRESS_NOT_FOUND', 'Address not found or does not belong to your account.', 404);
            }

            DB::transaction(function () use ($address) {
                $targetUserId = $address->user_id;
                Address::where('user_id', $targetUserId)->update(['is_default' => false]);
                $address->update(['is_default' => true]);
            });

            return ApiResponse::success($this->transformAddress($address->fresh()));
        });
    }

    /**
     * Find customer address safely by public_id or integer ID.
     */
    protected function findCustomerAddress(User $user, string $id): ?Address
    {
        $query = Address::where(function ($q) use ($id) {
            $q->where('public_id', $id);
            if (ctype_digit($id)) {
                $q->orWhere('id', (int) $id);
            }
        });

        // Non-admin customers can only access their own addresses
        if (!$user->isStaff()) {
            $query->where('user_id', $user->id);
        }

        return $query->first();
    }

    /**
     * Validate incoming address payload.
     */
    protected function validateAddress(Request $request, bool $isUpdate = false): array
    {
        $req = $isUpdate ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'fullName' => array_merge($req, ['string', 'max:150']),
            'full_name' => ['nullable', 'string', 'max:150'],
            'phone' => array_merge($req, ['string', 'max:30']),
            'alternatePhone' => ['nullable', 'string', 'max:30'],
            'alternate_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'addressLine1' => array_merge($req, ['string', 'max:255']),
            'address_line1' => ['nullable', 'string', 'max:255'],
            'addressLine2' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:150'],
            'city' => array_merge($req, ['string', 'max:100']),
            'state' => array_merge($req, ['string', 'max:100']),
            'pincode' => array_merge($req, [
                'string',
                'regex:/^[1-9][0-9]{5}$/',
            ]),
            'country' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', Rule::in(['home', 'work', 'other'])],
            'isDefault' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ], [
            'pincode.regex' => 'The pincode must be a valid 6-digit Indian PIN code (e.g. 400053).',
        ]);
    }

    /**
     * Extract attributes supporting both camelCase and snake_case keys.
     */
    protected function extractAttributes(array $validated): array
    {
        $data = [];

        if (isset($validated['fullName']) || isset($validated['full_name'])) {
            $data['full_name'] = $validated['fullName'] ?? $validated['full_name'];
        }
        if (isset($validated['phone'])) {
            $data['phone'] = $validated['phone'];
        }
        if (array_key_exists('alternatePhone', $validated) || array_key_exists('alternate_phone', $validated)) {
            $data['alternate_phone'] = $validated['alternatePhone'] ?? $validated['alternate_phone'];
        }
        if (array_key_exists('email', $validated)) {
            $data['email'] = $validated['email'];
        }
        if (isset($validated['addressLine1']) || isset($validated['address_line1'])) {
            $data['address_line1'] = $validated['addressLine1'] ?? $validated['address_line1'];
        }
        if (array_key_exists('addressLine2', $validated) || array_key_exists('address_line2', $validated)) {
            $data['address_line2'] = $validated['addressLine2'] ?? $validated['address_line2'];
        }
        if (array_key_exists('landmark', $validated)) {
            $data['landmark'] = $validated['landmark'];
        }
        if (isset($validated['city'])) {
            $data['city'] = $validated['city'];
        }
        if (isset($validated['state'])) {
            $data['state'] = $validated['state'];
        }
        if (isset($validated['pincode'])) {
            $data['pincode'] = $validated['pincode'];
        }
        if (isset($validated['country'])) {
            $data['country'] = $validated['country'];
        }
        if (isset($validated['type'])) {
            $data['type'] = strtolower($validated['type']);
        }
        if (array_key_exists('isDefault', $validated) || array_key_exists('is_default', $validated)) {
            $data['is_default'] = (bool)($validated['isDefault'] ?? $validated['is_default']);
        }

        return $data;
    }

    /**
     * Transform Address model into uniform Sonaraa API format.
     */
    protected function transformAddress(Address $address): array
    {
        return [
            'id' => $address->public_id,
            'type' => $address->type,
            'fullName' => $address->full_name,
            'phone' => $address->phone,
            'alternatePhone' => $address->alternate_phone,
            'email' => $address->email,
            'addressLine1' => $address->address_line1,
            'addressLine2' => $address->address_line2,
            'landmark' => $address->landmark,
            'city' => $address->city,
            'state' => $address->state,
            'pincode' => $address->pincode,
            'country' => $address->country ?? 'India',
            'isDefault' => (bool)$address->is_default,
            'createdAt' => $address->created_at?->toISOString(),
            'updatedAt' => $address->updated_at?->toISOString(),
        ];
    }
}

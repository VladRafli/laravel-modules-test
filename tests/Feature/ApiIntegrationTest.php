<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Laravel\Sanctum\Sanctum;
use Modules\Auth\Models\User;
use Modules\Product\Models\Product;
use Tests\TestCase;

class ApiIntegrationTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    /**
     * Test complete user registration and product creation flow
     */
    public function test_complete_user_registration_and_product_creation_flow(): void
    {
        // 1. Register a new user
        $userData = [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $registerResponse = $this->postJson('/api/v1/auth/register', $userData);

        $registerResponse->assertStatus(201)
            ->assertJsonStructure(['message', 'user', 'token']);

        $token = $registerResponse->json('token');

        // 2. Use the token to create a product
        $productData = [
            'name' => 'Test Product',
            'description' => 'A test product',
            'price' => 29.99,
            'stock' => 100,
        ];

        $productResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/v1/products', $productData);

        $productResponse->assertStatus(201)
            ->assertJson([
                'message' => 'Product created successfully',
                'data' => [
                    'name' => 'Test Product',
                    'price' => '29.99',
                    'stock' => 100
                ]
            ]);

        // 3. Verify product exists
        $this->assertDatabaseHas('products', [
            'name' => 'Test Product',
            'price' => 29.99
        ]);

        // 4. Retrieve all products
        $getAllResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/products');

        $getAllResponse->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    /**
     * Test complete user login and product management flow
     */
    public function test_complete_user_login_and_product_management_flow(): void
    {
        // 1. Create a user
        $user = User::factory()->create([
            'password' => bcrypt('password123')
        ]);

        // 2. Login
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $loginResponse->assertStatus(200);
        $token = $loginResponse->json('token');

        // 3. Create multiple products
        $products = [
            ['name' => 'Product 1', 'price' => 19.99, 'stock' => 50],
            ['name' => 'Product 2', 'price' => 39.99, 'stock' => 30],
            ['name' => 'Product 3', 'price' => 59.99, 'stock' => 20],
        ];

        $createdProductIds = [];
        foreach ($products as $productData) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])->postJson('/api/v1/products', $productData);

            $response->assertStatus(201);
            $createdProductIds[] = $response->json('data.id');
        }

        // 4. Get all products
        $getAllResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/products');

        $getAllResponse->assertStatus(200)
            ->assertJsonCount(3, 'data');

        // 5. Update a product
        $updateResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->putJson('/api/v1/products/' . $createdProductIds[0], [
            'name' => 'Updated Product 1',
            'price' => 25.99
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson([
                'data' => [
                    'name' => 'Updated Product 1',
                    'price' => '25.99'
                ]
            ]);

        // 6. Delete a product
        $deleteResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->deleteJson('/api/v1/products/' . $createdProductIds[2]);

        $deleteResponse->assertStatus(200)
            ->assertJson(['message' => 'Product deleted successfully']);

        // 7. Verify only 2 products remain
        $finalGetResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/products');

        $finalGetResponse->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    /**
     * Test authentication across different modules
     */
    public function test_authentication_works_across_modules(): void
    {
        // Create products first (for testing retrieval)
        Product::factory()->count(3)->create();

        // Test that unauthenticated requests fail across all modules
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422); // Missing data
        $this->getJson('/api/v1/products')->assertStatus(401); // No auth
        $this->postJson('/api/v1/products', [])->assertStatus(401); // No auth

        // Register and get token
        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $registerResponse = $this->postJson('/api/v1/auth/register', $userData);
        $token = $registerResponse->json('token');

        // Test that the same token works for all protected endpoints
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->withHeaders($headers)->getJson('/api/v1/products')->assertStatus(200);

        $this->withHeaders($headers)->postJson('/api/v1/products', [
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 10
        ])->assertStatus(201);
    }

    /**
     * Test error handling across modules
     */
    public function test_error_handling_across_modules(): void
    {
        // Test validation errors
        $this->postJson('/api/v1/auth/register', [
            'email' => 'invalid-email'
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'invalid-email',
            'password' => 'short'
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['email']);

        // Test with authentication
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123'
        ])->json('token');

        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->withHeaders($headers)->postJson('/api/v1/products', [
            'price' => -10, // Invalid
            'stock' => 'not-a-number' // Invalid
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['name', 'price', 'stock']);
    }

    /**
     * Test API responses are consistent across modules
     */
    public function test_api_responses_are_consistent_across_modules(): void
    {
        // Register user
        $registerResponse = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        // Check response structure
        $registerResponse->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'user' => ['id', 'name', 'email'],
                'token'
            ]);

        $token = $registerResponse->json('token');

        // Create product
        $productResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/v1/products', [
            'name' => 'Test Product',
            'price' => 29.99,
            'stock' => 100
        ]);

        // Check response structure
        $productResponse->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'name', 'price', 'stock']
            ]);

        // Both should have consistent message format
        $this->assertEquals('Registration successful', $registerResponse->json('message'));
        $this->assertEquals('Product created successfully', $productResponse->json('message'));
    }

    /**
     * Test performance with multiple concurrent operations
     */
    public function test_multiple_operations_performance(): void
    {
        // Create user and get token
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123'
        ])->json('token');

        $headers = ['Authorization' => 'Bearer ' . $token];

        // Create multiple products rapidly
        $productIds = [];
        for ($i = 1; $i <= 10; $i++) {
            $response = $this->withHeaders($headers)->postJson('/api/v1/products', [
                'name' => "Product {$i}",
                'price' => rand(10, 100),
                'stock' => rand(1, 50)
            ]);

            $response->assertStatus(201);
            $productIds[] = $response->json('data.id');
        }

        // Verify all products were created
        $getAllResponse = $this->withHeaders($headers)->getJson('/api/v1/products');
        $getAllResponse->assertStatus(200)->assertJsonCount(10, 'data');

        // Update all products
        foreach ($productIds as $id) {
            $this->withHeaders($headers)->putJson("/api/v1/products/{$id}", [
                'name' => "Updated Product {$id}"
            ])->assertStatus(200);
        }

        // Delete half of them
        $toDelete = array_slice($productIds, 0, 5);
        foreach ($toDelete as $id) {
            $this->withHeaders($headers)->deleteJson("/api/v1/products/{$id}")
                ->assertStatus(200);
        }

        // Verify correct count remains
        $finalResponse = $this->withHeaders($headers)->getJson('/api/v1/products');
        $finalResponse->assertStatus(200)->assertJsonCount(5, 'data');
    }
}

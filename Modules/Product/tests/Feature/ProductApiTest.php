<?php

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Laravel\Sanctum\Sanctum;
use App\Models\User;
use Modules\Product\Models\Product;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a user and authenticate for protected routes
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    /**
     * Test getting all products
     */
    public function test_can_get_all_products(): void
    {
        Product::factory()->count(3)->create();

        $response = $this->getJson('/api/v1/products');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'description',
                        'price',
                        'stock',
                        'is_active',
                        'created_at',
                        'updated_at'
                    ]
                ]
            ]);

        $this->assertCount(3, $response->json('data'));
    }

    /**
     * Test getting empty products list
     */
    public function test_can_get_empty_products_list(): void
    {
        $response = $this->getJson('/api/v1/products');

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Products retrieved successfully',
                'data' => []
            ]);
    }

    /**
     * Test creating a new product
     */
    public function test_can_create_product(): void
    {
        $productData = [
            'name' => $this->faker->name,
            'description' => $this->faker->text,
            'price' => $this->faker->randomFloat(2, 10, 1000),
            'stock' => $this->faker->numberBetween(0, 100),
        ];

        $response = $this->postJson('/api/v1/products', $productData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'name',
                    'description',
                    'price',
                    'stock',
                    'is_active',
                    'created_at',
                    'updated_at'
                ]
            ]);

        $this->assertDatabaseHas('products', [
            'name' => $productData['name'],
            'price' => $productData['price'],
            'stock' => $productData['stock']
        ]);
    }

    /**
     * Test creating product with invalid data
     */
    public function test_product_creation_requires_valid_data(): void
    {
        $response = $this->postJson('/api/v1/products', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price', 'stock']);
    }

    /**
     * Test creating product with negative price
     */
    public function test_product_creation_rejects_negative_price(): void
    {
        $productData = [
            'name' => $this->faker->name,
            'price' => -10,
            'stock' => 50,
        ];

        $response = $this->postJson('/api/v1/products', $productData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
    }

    /**
     * Test creating product with negative stock
     */
    public function test_product_creation_rejects_negative_stock(): void
    {
        $productData = [
            'name' => $this->faker->name,
            'price' => 25.99,
            'stock' => -5,
        ];

        $response = $this->postJson('/api/v1/products', $productData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['stock']);
    }

    /**
     * Test getting a specific product
     */
    public function test_can_get_specific_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->getJson("/api/v1/products/{$product->id}");

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Product retrieved successfully',
                'data' => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'price' => $product->price,
                    'stock' => $product->stock,
                ]
            ]);
    }

    /**
     * Test getting non-existent product
     */
    public function test_returns_404_for_non_existent_product(): void
    {
        $response = $this->getJson('/api/v1/products/999');

        $response->assertStatus(404);
    }

    /**
     * Test updating a product
     */
    public function test_can_update_product(): void
    {
        $product = Product::factory()->create([
            'name' => 'Original Product',
            'price' => 50.00
        ]);

        $updateData = [
            'name' => 'Updated Product',
            'price' => 75.99
        ];

        $response = $this->putJson("/api/v1/products/{$product->id}", $updateData);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Product updated successfully',
                'data' => [
                    'id' => $product->id,
                    'name' => 'Updated Product',
                    'price' => '75.99'
                ]
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product',
            'price' => 75.99
        ]);
    }

    /**
     * Test partial product update
     */
    public function test_can_partially_update_product(): void
    {
        $product = Product::factory()->create([
            'name' => 'Original Product',
            'price' => 50.00,
            'stock' => 100
        ]);

        $updateData = [
            'name' => 'Updated Product'
            // Only updating name, price and stock should remain the same
        ];

        $response = $this->putJson("/api/v1/products/{$product->id}", $updateData);

        $response->assertStatus(200);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product',
            'price' => 50.00, // Should remain unchanged
            'stock' => 100     // Should remain unchanged
        ]);
    }

    /**
     * Test updating product with invalid data
     */
    public function test_product_update_validates_data(): void
    {
        $product = Product::factory()->create();

        $updateData = [
            'price' => -10, // Invalid negative price
            'stock' => -5   // Invalid negative stock
        ];

        $response = $this->putJson("/api/v1/products/{$product->id}", $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price', 'stock']);
    }

    /**
     * Test deleting a product
     */
    public function test_can_delete_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->deleteJson("/api/v1/products/{$product->id}");

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Product deleted successfully'
            ]);

        $this->assertDatabaseMissing('products', [
            'id' => $product->id
        ]);
    }

    /**
     * Test deleting non-existent product
     */
    public function test_returns_404_when_deleting_non_existent_product(): void
    {
        $response = $this->deleteJson('/api/v1/products/999');

        $response->assertStatus(404);
    }

    /**
     * Test unauthenticated access to products
     */
    public function test_products_require_authentication(): void
    {
        // Make request without acting as any user
        $this->app['auth']->forgetGuards();

        $response = $this->getJson('/api/v1/products');

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthorized'
            ]);
    }

    /**
     * Test all product endpoints require authentication
     */
    public function test_all_product_endpoints_require_authentication(): void
    {
        // Reset authentication
        $this->app['auth']->forgetGuards();

        $product = Product::factory()->create();

        // Test all endpoints without authentication
        $this->getJson('/api/v1/products')->assertStatus(401);
        $this->postJson('/api/v1/products', [])->assertStatus(401);
        $this->getJson("/api/v1/products/{$product->id}")->assertStatus(401);
        $this->putJson("/api/v1/products/{$product->id}", [])->assertStatus(401);
        $this->deleteJson("/api/v1/products/{$product->id}")->assertStatus(401);
    }
}

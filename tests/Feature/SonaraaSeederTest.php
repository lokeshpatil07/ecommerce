<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SonaraaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_all_entities(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Check Admins & Customers
        $this->assertDatabaseHas('users', ['email' => 'admin@sonaraa.com', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['email' => 'priya@example.com', 'role' => 'customer']);

        // Check Categories & Products
        $this->assertGreaterThanOrEqual(5, Category::count());
        $this->assertGreaterThanOrEqual(8, Product::count());

        // Check Orders & Reviews
        $this->assertEquals(5, Order::count());
        $this->assertEquals(4, Review::count());
    }
}

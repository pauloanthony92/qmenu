<?php

namespace Database\Seeders;

use App\Models\Restaurant;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call(DemoRestaurantsSeeder::class);

        // A conta de teste é dona dos dois restaurantes de exemplo.
        $user = User::where('email', 'test@example.com')->first();
        foreach (Restaurant::whereIn('slug', ['taberna', 'aurora'])->get() as $restaurant) {
            $user->restaurants()->syncWithoutDetaching([$restaurant->id => ['role' => 'owner']]);
        }
    }
}

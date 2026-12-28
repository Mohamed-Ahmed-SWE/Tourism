<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Attraction;
use App\Models\Category;
use App\Models\Governorate;
use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Models\ItineraryType;
use App\Models\Review;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sample data for trying the project on your own computer.
 * Run it after the main seeders: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $tourist = $this->user('demo', 'Demo', 'Tourist', 'tourist');
        $staff = $this->user('staff', 'Demo', 'Staff', 'Attraction_Staff');
        $admin = User::where('username', 'superadmin')->first() ?? $tourist;

        // name, city, governorate, picture, price, map
        $places = [
            ['The Great Sphinx', 'Giza', 'Giza', 3, 200, '29.9753,31.1376'],
            ['Nile Felucca Trip', 'Aswan', 'Aswan', 1, 150, '24.0889,32.8998'],
            ['Edfu Temple', 'Edfu', 'Aswan', 5, 180, '24.9779,32.8734'],
            ['Philae Temple', 'Aswan', 'Aswan', 7, 220, '24.0251,32.8842'],
        ];
        $categories = Category::pluck('id');
        $attractions = collect();

        foreach ($places as $i => [$name, $city, $governorate, $picture, $price, $map]) {
            Storage::disk('public')->put("demo/{$picture}.jpg", file_get_contents(public_path("images/image{$picture}.jpg")));

            $attraction = Attraction::updateOrCreate(['AttractionName' => $name], [
                'Description' => 'Sample text for the demo. A short description of the place goes here.',
                'Address' => $city,
                'City' => $city,
                'LocationLink' => "https://www.google.com/maps?q={$map}",
                'Img' => "demo/{$picture}.jpg",
                'EntryFee' => $price,
                'Status' => 'Available',
                'AdminId' => $admin->id,
                'GovernorateId' => Governorate::where('Name', 'like', "%{$governorate}%")->value('id') ?? Governorate::value('id'),
                'expected_duration' => 120,
            ]);
            $attraction->categories()->sync([$categories[$i % $categories->count()]]);
            $attractions->push($attraction);

            Review::firstOrCreate(
                ['tourist_id' => $tourist->id, 'attraction_id' => $attraction->id],
                ['rating' => 4 + $i % 2, 'comment' => 'Sample review for the demo.']
            );
        }

        $staff->attractionStaff()->firstOrCreate(['attraction_id' => $attractions[0]->id]);

        $article = Article::firstOrCreate(['ArticleHeading' => 'Sample article'], [
            'ArticleBody' => 'Sample text for the demo.',
            'Img' => 'demo/5.jpg',
            'AdminId' => $admin->id,
        ]);
        $article->attractions()->sync([$attractions[2]->id]);

        $trip = Itinerary::firstOrCreate(['user_id' => $tourist->id, 'name' => 'Two days in Aswan'], [
            'uuid' => (string) Str::uuid(),
            'type_id' => ItineraryType::firstOrCreate(['name' => 'Weekend Trip'])->id,
            'description' => 'Sample trip for the demo.',
            'public' => true,
        ]);

        foreach ([1, 3] as $day => $index) {
            ItineraryItem::updateOrCreate(['itinerary_id' => $trip->uuid, 'attraction_id' => $attractions[$index]->id], [
                'uuid' => (string) Str::uuid(),
                'date' => today()->addDays($day + 1)->toDateString(),
                'quantity' => 2,
                'TicketTypeId' => TicketType::value('id'),
                'position' => 1,
            ]);
        }
    }

    private function user(string $username, string $firstname, string $lastname, string $role): User
    {
        $user = User::firstOrNew(['email' => "{$username}@example.com"]);
        $user->forceFill([
            'username' => $username,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'password' => 'password',
            'email_verified_at' => now(),
        ])->save();

        return $user->syncRoles([$role]);
    }
}

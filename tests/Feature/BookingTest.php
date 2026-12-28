<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Attraction;
use App\Models\CartItem;
use App\Models\Governorate;
use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Models\ItineraryType;
use App\Models\Review;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Attraction $attraction;
    private TicketType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->user = User::factory()->create();
        $this->type = TicketType::create(['Title' => 'student', 'Description' => '-', 'DiscountAmount' => 0]);
        $governorate = new Governorate();
        $governorate->forceFill(['Name' => 'Giza'])->save();
        $this->attraction = Attraction::create([
            'AttractionName' => 'Great Sphinx', 'Description' => 'A statue', 'LocationLink' => 'https://example.com',
            'Img' => 'x.jpg', 'EntryFee' => 100, 'Status' => 'Available',
            'AdminId' => User::factory()->create()->id, 'GovernorateId' => $governorate->id,
        ]);
    }

    private function cartItem(array $data = []): CartItem
    {
        return CartItem::create($data + [
            'user_id' => $this->user->id, 'attraction_id' => $this->attraction->id, 'ticket_type_id' => $this->type->id,
            'quantity' => 2, 'date' => today()->toDateString(), 'time' => 'morning',
        ]);
    }

    private function ticket(array $data = []): Ticket
    {
        return Ticket::create($data + [
            'TouristId' => $this->user->id, 'Attraction' => $this->attraction->id, 'TicketTypesId' => $this->type->id,
            'Quantity' => 2, 'BookingTime' => now(), 'TotalCost' => 200, 'VisitDate' => today()->toDateString(),
            'PhoneNumber' => '0100', 'state' => 'valid',
        ]);
    }

    private function itinerary(User $owner, bool $public = false, string $name = 'Trip'): Itinerary
    {
        $type = ItineraryType::firstOrCreate(['name' => 'Custom']);

        return Itinerary::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $owner->id, 'type_id' => $type->id,
            'name' => $name, 'description' => '-', 'public' => $public,
        ]);
    }

    private function article(): Article
    {
        return Article::create(['ArticleHeading' => 'Old', 'ArticleBody' => 'Text', 'Img' => 'a.jpg', 'AdminId' => $this->attraction->AdminId]);
    }

    public function test_a_tourist_cannot_change_articles(): void
    {
        $article = $this->article();
        Sanctum::actingAs($this->user);

        $this->postJson('/api/articles', ['ArticleHeading' => 'x', 'ArticleBody' => 'x', 'Img' => 'x'])->assertForbidden();
        $this->putJson("/api/articles/{$article->id}", ['ArticleHeading' => 'Hacked'])->assertForbidden();
        $this->deleteJson("/api/articles/{$article->id}")->assertForbidden();
        $this->assertSame('Old', $article->fresh()->ArticleHeading);
    }

    public function test_a_user_with_permission_can_create_an_article(): void
    {
        Permission::create(['name' => 'create_article', 'guard_name' => 'web']);
        $this->user->givePermissionTo('create_article');
        Sanctum::actingAs($this->user);

        $this->postJson('/api/articles', ['ArticleHeading' => 'New', 'ArticleBody' => 'Text', 'Img' => 'a.jpg'])->assertCreated();
        $this->assertDatabaseHas('articles', ['ArticleHeading' => 'New', 'AdminId' => $this->user->id]);
    }

    public function test_articles_are_listed_with_their_author(): void
    {
        $this->article();

        $this->getJson('/api/articles')->assertOk()->assertJsonPath('data.0.admin.id', $this->attraction->AdminId);
    }

    public function test_the_api_shows_real_ratings(): void
    {
        Review::create(['rating' => 2, 'comment' => 'ok', 'tourist_id' => $this->user->id, 'attraction_id' => $this->attraction->id]);

        $data = $this->getJson('/api/attractions')->assertOk()->json('data.attractions.great-sphinx');
        $this->assertEquals([2, 1], [$data['rating'], $data['reviewCount']]);
    }

    public function test_reviews_do_not_show_emails(): void
    {
        Review::create(['rating' => 2, 'comment' => 'ok', 'tourist_id' => $this->user->id, 'attraction_id' => $this->attraction->id]);

        $this->getJson('/api/attractions/great-sphinx/reviews')->assertOk()->assertDontSee($this->user->email);
    }

    public function test_bad_booking_details_get_a_clear_answer(): void
    {
        $this->postJson('/api/payment/great-sphinx', [])->assertStatus(422)->assertJsonValidationErrors(['date', 'guests']);
    }

    public function test_api_registration_refuses_a_used_username(): void
    {
        $this->postJson('/api/register', [
            'username' => $this->user->username, 'firstname' => 'A', 'lastname' => 'B', 'email' => 'new@example.com',
            'password' => 'password1', 'password_confirmation' => 'password1',
        ])->assertOk()->assertJsonPath('error', 1);
    }

    public function test_a_past_date_cannot_be_booked(): void
    {
        $data = ['attraction_id' => $this->attraction->id, 'date' => today()->subDay()->toDateString(), 'time' => 'morning', 'quantity' => 1, 'ticket_type_id' => $this->type->id];

        $this->actingAs($this->user)->post('/cart/add/great-sphinx', $data)->assertSessionHasErrors('date');
        Sanctum::actingAs($this->user);
        $this->postJson('/api/cart/add', $data)->assertStatus(422);
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_an_expired_cart_item_cannot_be_checked_out(): void
    {
        $this->cartItem(['date' => today()->subDay()->toDateString()]);
        Sanctum::actingAs($this->user);

        $this->postJson('/api/cart/checkout', ['PhoneNumber' => '0100'])->assertStatus(422);
        $this->actingAs($this->user, 'web')->post('/cart/process-checkout', ['PhoneNumber' => '0100', 'state' => 'valid']);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_checkout_only_needs_a_phone_and_keeps_the_time(): void
    {
        $this->cartItem();
        $this->actingAs($this->user)->get('/cart/checkout')->assertOk()->assertDontSee('AttractionStaffId');

        $this->post('/cart/process-checkout', ['PhoneNumber' => '0100', 'state' => 'not valid'])->assertRedirect(route('cart.confirmation'));

        $ticket = Ticket::first();
        $this->assertSame('valid', $ticket->state);
        $this->assertSame('morning', $ticket->TimeSlot);
        $this->assertEquals(200, $ticket->TotalCost);
        $this->assertDatabaseCount('cart_items', 0);
        $this->get("/tickets/{$ticket->id}")->assertOk()->assertSee('morning');
    }

    public function test_removing_a_cart_item_removes_the_chosen_one(): void
    {
        $first = $this->cartItem();
        $second = $this->cartItem(['date' => today()->addDay()->toDateString()]);

        $this->actingAs($this->user)->get('/cart')->assertOk();
        $this->delete("/cart/remove/{$second->id}")->assertRedirect(route('cart.index'));
        $this->assertNotNull($first->fresh());
        $this->assertNull($second->fresh());
    }

    public function test_a_cart_item_of_another_user_cannot_be_touched(): void
    {
        $item = $this->cartItem();

        $this->actingAs(User::factory()->create())->delete("/cart/remove/{$item->id}");
        $this->post("/cart/update/{$item->id}", ['quantity' => 9]);
        $this->assertSame(2, (int) $item->fresh()->quantity);
    }

    public function test_an_unknown_attraction_gives_404(): void
    {
        $this->actingAs($this->user)->get('/attractions/not-here')->assertNotFound();
    }

    public function test_the_api_ticket_has_its_attraction(): void
    {
        $ticket = $this->ticket();
        Sanctum::actingAs($this->user);

        $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->assertJsonPath('data.attraction.title', 'Great Sphinx');
    }

    public function test_assigned_staff_can_use_a_ticket_only_once(): void
    {
        $ticket = $this->ticket();
        $staff = User::factory()->create();
        $staff->assignRole(Role::create(['name' => 'Attraction_Staff', 'guard_name' => 'web']));
        $staff->attractionStaff()->create(['attraction_id' => $this->attraction->id]);
        $data = ['encrypted_data' => Crypt::encryptString(json_encode(['id' => $ticket->id]))];
        Sanctum::actingAs($staff);

        $this->postJson('/api/validate-ticket', $data)->assertOk()->assertJson(['valid' => true, 'guestType' => 'student']);
        $this->postJson('/api/validate-ticket', $data)->assertStatus(400);
        $this->assertSame($staff->id, $ticket->fresh()->AttractionStaffId);
    }

    public function test_a_tourist_cannot_validate_tickets(): void
    {
        $ticket = $this->ticket();
        Sanctum::actingAs($this->user);

        $this->postJson('/api/validate-ticket', ['encrypted_data' => Crypt::encryptString(json_encode(['id' => $ticket->id]))])->assertForbidden();
    }

    public function test_a_tourist_cannot_open_the_admin_panel(): void
    {
        $this->user->assignRole(Role::create(['name' => 'tourist', 'guard_name' => 'web']));

        $this->actingAs($this->user)->get('/admin')->assertNotFound();
    }

    public function test_an_admin_can_open_the_tickets_page(): void
    {
        $this->ticket();
        Permission::create(['name' => 'view_any_ticket', 'guard_name' => 'web']);
        $this->user->assignRole(Role::create(['name' => 'admin', 'guard_name' => 'web'])->givePermissionTo('view_any_ticket'));

        $this->actingAs($this->user)->get('/admin/tickets')->assertOk()->assertSee('Great Sphinx');
    }

    public function test_itinerary_search_works(): void
    {
        $this->itinerary($this->user, true, 'Nile week');
        $this->itinerary($this->user, true, 'Red Sea');

        $this->actingAs($this->user)->get('/itineraries?query=Nile')->assertOk()->assertSee('Nile week')->assertDontSee('Red Sea');
        $this->get('/my-itineraries?query=Nile')->assertOk()->assertDontSee('Red Sea');
    }

    public function test_opening_the_designer_of_another_user_leads_to_the_public_page(): void
    {
        $trip = $this->itinerary(User::factory()->create(), true);

        $this->actingAs($this->user)->get("/itinerary/designer/{$trip->uuid}")->assertRedirect("/itineraries/{$trip->uuid}");
    }

    public function test_a_public_itinerary_can_be_copied_but_a_private_one_cannot(): void
    {
        $other = User::factory()->create();
        $public = $this->itinerary($other, true);
        $private = $this->itinerary($other);

        $this->actingAs($this->user)->post("/itinerary/copy/{$public->uuid}")->assertRedirect();
        $this->assertSame(1, Itinerary::where('user_id', $this->user->id)->count());
        $this->post("/itinerary/copy/{$private->uuid}")->assertForbidden();
        $this->post('/cart/add-itinerary', ['itinerary_uuid' => $private->uuid])->assertForbidden();
    }

    public function test_saving_an_older_itinerary_changes_that_one_and_can_make_it_private(): void
    {
        $old = $this->itinerary($this->user, true, 'Old');
        $this->travel(1)->minutes();
        $new = $this->itinerary($this->user, true, 'New');

        $this->actingAs($this->user)->post('/itinerary/update', ['itinerary_uuid' => $old->uuid, 'name' => 'Changed', 'type_id' => $old->type_id]);

        $this->assertSame('Changed', $old->fresh()->name);
        $this->assertFalse($old->fresh()->public);
        $this->assertSame('New', $new->fresh()->name);
    }

    public function test_adding_an_itinerary_twice_adds_to_the_same_cart_items(): void
    {
        $trip = $this->itinerary($this->user);
        ItineraryItem::create(['uuid' => (string) Str::uuid(), 'itinerary_id' => $trip->uuid, 'attraction_id' => $this->attraction->id,
            'date' => today()->toDateString(), 'quantity' => 1, 'TicketTypeId' => $this->type->id, 'position' => 1]);

        $this->actingAs($this->user)->post('/cart/add-itinerary', ['itinerary_uuid' => $trip->uuid]);
        $this->post('/cart/add-itinerary', ['itinerary_uuid' => $trip->uuid]);

        $this->assertDatabaseCount('cart_items', 1);
        $this->assertSame(2, (int) CartItem::first()->quantity);
    }
}

# Tourism Website

This website helps tourists to explore places in Egypt and plan their trips.

Visitors can browse attractions, book tickets and write reviews. Staff manage the site from an admin panel, and a REST API serves the mobile app.

![Home page](docs/home.png)

## Demo

[Watch the demo video](docs/demo.mp4)

## What it does

- **Tourists** search places, add visits to a cart, book tickets and write reviews.
- **Trip planner:** build a trip day by day, share it, or copy a public one.
- **Tickets** have a QR code. Staff scan it, and it works once, on the visit date only.
- **Admins** manage places, tickets, articles, users and roles from the admin panel.
- **REST API** for the mobile app: see [api-documentation.md](api-documentation.md).

## Pictures

| Place | Cart |
|---|---|
| ![Place page](docs/place.png) | ![Cart](docs/cart.png) |

| Ticket | Trip planner |
|---|---|
| ![Ticket](docs/ticket.png) | ![Trip planner](docs/trip.png) |

| Admin panel | Phone |
|---|---|
| ![Admin panel](docs/admin.png) | <img src="docs/phone.png" alt="Phone" width="240"> |

The pictures show sample data only.

## How it works

```mermaid
flowchart LR
    T[Tourist] --> W[Website]
    M[Mobile app] --> A[REST API]
    S[Admin] --> P[Admin panel]
    W --> L[Laravel app]
    A --> L
    P --> L
    L --> D[(MySQL)]
```

Built with Laravel 11, Filament 3, Sanctum, Tailwind CSS and MySQL.

## Run it

You need PHP 8.2 or newer (with `intl`, `gd`, `exif`, `zip`), Composer, Node.js and MySQL.

1. Get the code and the libraries:

   ```bash
   git clone https://github.com/Mohamed-Ahmed-SWE/Tourism.git
   cd Tourism
   composer install
   npm install && npm run build
   ```

2. Make the settings file, then put your database name and password in `.env`:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   To run without a mail server, set `MAIL_MAILER=log`.

3. Make the tables and the sample data:

   ```bash
   php artisan migrate --seed
   php artisan db:seed --class=DemoSeeder
   php artisan storage:link
   ```

4. Start it:

   ```bash
   php artisan serve
   ```

Open `http://localhost:8000`. The admin panel is at `/admin`.

The sample users are `demo@example.com` (tourist) and `staff@example.com` (ticket staff), with the password `password`. The admin user is in `database/seeders/UsersTableSeeder.php`. Change these before you put the site online.

## Tests

```bash
php artisan test
```

The tests use a temporary SQLite database, so your data is safe. They also run on GitHub with every push.

## Limits

- Payment is a demo. The card is not charged, and tickets are made without paying.
- Ticket types have a discount in the database, but the price does not use it yet.
- Booking confirmation emails are not sent yet.
- The QR picture is made by an outside service (`api.qrserver.com`). It gets only the encrypted text.

## Credits

The admin panel started from the [SuperDuper Filament Starter Kit](https://github.com/riodwanto/superduper-filament-starter-kit) by Rio Dewanto P.

## License

MIT. See [LICENSE](LICENSE).

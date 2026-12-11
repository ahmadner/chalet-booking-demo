# Chalet Booking Platform (demo)

**Live demo:** [https://chalet.ahmadner.top/](https://chalet.ahmadner.top/)

Working copy of the chalet booking site I built, with an availability calendar, weekend pricing, extras and an admin dashboard. All chalets, guests and bookings are fictional.

![Chalet Booking Platform (demo) screenshot](docs/chalet.png)
![Chalet Booking Platform (demo) screenshot](docs/chalet-admin.png)

## Features

- Two-month availability calendar; booked nights cannot be selected
- Weekend (Thu/Fri) pricing, per-night and per-stay extras, live quote
- Double-booking protection inside a `BEGIN IMMEDIATE` transaction
- Server-side validation, CSRF tokens and per-session rate limits
- Admin dashboard (login `demo` / `demo1234`): filter, confirm or cancel bookings, 30-day occupancy, monthly revenue

## Tech stack

PHP 8, SQLite, vanilla JS, CSRF, rate limiting. No framework and no build step, so it runs on plain shared hosting.

## Run it locally

Requires PHP 8.1+ with the `pdo_sqlite` extension.

```bash
git clone https://github.com/ahmadner/chalet-booking-demo.git
cd chalet-booking-demo
php -S localhost:8000
# open http://localhost:8000
```

The SQLite database is created and seeded automatically on the first request. In production it lives outside the web root (`~/demo-data/`) and is rebuilt every 24 hours, so visitors can click around freely.

## About the data

Everything shown (names, people, numbers, books, bookings) is fictional seed data. No real client data is included.

## Author

Built by **Ahmad Nueirat**, Full Stack Developer & DevOps Engineer.
[Portfolio](https://ahmadner.github.io/) · [Services](https://services.ahmadner.top/) · [LinkedIn](https://www.linkedin.com/in/ahmadner/) · [Upwork](https://www.upwork.com/freelancers/~01c0e5e3dfc3cd498b)

Need your app deployed, Dockerized or wired into CI/CD? See the [fixed-price packages](https://services.ahmadner.top/#packages).

## License

MIT

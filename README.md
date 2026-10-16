# H2O

Laravel, Inertia.js, and Vue dealership management platform.

## Docker development

Start Docker Desktop and run:

```bash
docker compose up --build -d
```

Open http://localhost:8081. The environment includes PHP-FPM, Nginx, MySQL,
Redis, the queue worker, Laravel scheduler, and the Vite development server.

```bash
docker compose ps
docker compose logs -f app web queue vite
composer docker:test
docker compose down
```

See [Docker development](docs/docker-development.md) for configuration,
database access, legacy data import, and reset instructions.

## Report CSV exports

CSV exports run on the dedicated `reports` queue and write files in batches of
200 rows. The Docker `reports-worker` processes one export at a time, with a
600-second job timeout, a 192 MB PHP memory limit and a 256 MB container limit.
It is included in `docker compose up --build -d`.

Files are private to the requesting user and expire 24 hours after generation.
The scheduler removes expired exports hourly. Partial files are deleted after
failed generation. The existing 100,000-row CSV limit remains visible in the
file and the report screen when reached.

For a native installation, run a separate supervised worker as the application
user, sharing the application's private storage:

```bash
php -d memory_limit=192M -d max_execution_time=0 artisan queue:work reports --queue=reports --sleep=2 --tries=1 --timeout=600 --memory=160 --max-jobs=50
```

Report print views read at most 5,000 rows / 50,000 cells and shorten long text.
CSV preserves the full cell text. VRT17 rejects results above 5,000 vehicles;
narrow the period rather than producing an incomplete return.

## Lead email imports

Lead email imports read one message at a time, up to the command's message limit.
Messages larger than 10 MB remain unread for manual review; the application log
records the dealer and message UID without storing its contents or credentials.

## Native development

```bash
composer dev
```

---

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

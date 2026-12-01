<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Project approval PDFs

The project form accepts PDFs up to 10 MB (10,485,760 bytes). Set the web PHP configuration to `upload_max_filesize=10M` and `post_max_size=12M` or higher to allow the file and the rest of the form. If your web server also limits request bodies, allow at least 12 MB there.

For Laravel's local development server, update the PHP configuration shown by `php --ini` and restart `php artisan serve`. Approval PDFs are stored on the private disk under `storage/app/private/project-approvals`. Use persistent storage for that directory when deploying, and back it up with the database.

## Core backend smoke tests

From `C:\AssocMap v2\web`, run this in PowerShell:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\smoke.ps1
```

Prerequisites are Docker Desktop running Linux x86-64 containers on a local context, PHP 8.4 with `pdo_pgsql`, Composer dependencies installed with `composer install`, and a free loopback port 55433. The runner starts a fresh PostGIS container and stops it on exit. Expect six smoke tests to pass with zero skips. The guarded PHPUnit bootstrap uses synthetic fixtures and rejects an unsafe database target or cached Laravel configuration.

### Backend workflows

- A current President opens their association to applications. Guests submit a new membership application. The assigned Field Officer confirms they've reviewed the application and records any available FishR or RSBSA number. Only that association’s current President decides. Approval makes one roster entry, and the existing roster claim is the account-linking path.
- Assigned Field Officers record project deliveries, trainings, attendance, visits, harvests and sales. The existing admin harvest and sales routes are available. The staff monitoring summary compares delivery and harvest quantities with like-unit targets and gross sales with expected income.
- A verified member reports issues on their own project. The assigned Field Officer resolves them. An admin closes the project after a final visit and resolution of outstanding issues. Sale income is an indicator in the summary.
- Admins and assigned Field Officers manage sites. Editing a site unpublishes it until it is reviewed again. `GET /map/project-sites.geojson` exposes published pins on approved, unarchived, non-cancelled projects of unarchived associations. Municipality comes from each site’s barangay.

PostgreSQL deployments require `btree_gist` and PostGIS. Use a development migration role authorized to install the extensions or enable them first in the intended development database. If PostGIS is absent, the site migration installs it in the `extensions` schema. Review grants and use the existing Laravel database connection for public map delivery.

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

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

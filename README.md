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

## Carga de datos y rendimiento

Las tablas administrativas y de facturación consultan sus registros en Laravel mediante paginación del servidor. Los endpoints paginados aceptan `page` y `per_page`, con límites para evitar respuestas sin acotar; los filtros se aplican antes de paginar. El historial de notificaciones también usa páginas de 20 elementos y carga más resultados al desplazarse, con deduplicación por ID, estado de carga y opción de reintento.

Las lecturas de referencia elegibles pueden usar la caché en memoria de Vue: tiene un máximo de 40 entradas y 30 segundos de TTL, y se invalida al completar una escritura. Las lecturas de tablas que cambian con frecuencia no se guardan en esa caché. En Laravel, los catálogos de referencia usan caché con invalidación cuando se actualizan. Las búsquedas de usuarios y auditoría se aplican en el servidor; las solicitudes reemplazadas se cancelan y la búsqueda se retrasa para evitar peticiones por cada tecla.

Los formularios y paneles administrativos secundarios se cargan bajo demanda. La entrada Vue importa cada página solo cuando existe su contenedor; en facturación, el encabezado y sus controles se renderizan desde Blade antes de montar Vue y el espacio de contenido se reserva para reducir LCP y CLS. La cabecera del panel reserva su altura y el estado de la barra lateral se aplica desde el `<head>` para evitar saltos al inicializar JavaScript. Las tablas muestran estados de carga parciales mediante `TableSkeleton.vue`; el historial de notificaciones presenta carga inicial, carga progresiva y errores recuperables mediante `InfiniteScrollLoader.vue`.

Para validar cambios de rendimiento, ejecutar las pruebas PHP relacionadas y `npm run build`. Las mediciones locales deben compararse con el mismo conjunto de datos y entorno; los tiempos de desarrollo no representan por sí solos el rendimiento de producción.

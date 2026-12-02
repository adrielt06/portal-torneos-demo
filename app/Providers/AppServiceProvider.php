<?php

namespace App\Providers;

use App\Sesion\ManejadorSinHuella;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services. Nada de acá consulta la base.
     */
    public function boot(): void
    {
        // Reemplaza el manejador "database" por uno que no guarda IP ni navegador.
        Session::extend('database', function (Application $app) {
            $config = $app['config'];

            // SessionManager arma el Store (cookie, serialización) con lo que devuelve esto: solo el manejador.
            return new ManejadorSinHuella(
                $app['db']->connection($config->get('session.connection')),
                $config->get('session.table'),
                $config->get('session.lifetime'),
                $app
            );
        });

        // Solo en producción, y sin mirar encabezados reenviados (X-Forwarded-*).
        if ($this->app->environment('production')) {
            URL::forceHttps();

            // Con APP_URL https, los enlaces y redirecciones tampoco dependen del encabezado Host.
            $url = (string) config('app.url');
            if (str_starts_with($url, 'https://')) {
                URL::useOrigin($url);
            }
        }
    }
}

#!/usr/bin/env sh
set -e

cd /var/www/html

case "${DB_CONNECTION:-mysql}" in
    mysql|mariadb)
        echo "Esperando a la base de datos ${DB_HOST:-mariadb}:${DB_PORT:-3306}..."

        intento=0
        until php /usr/local/share/tiendaleva/ensure-db.php wait 2>/dev/null; do
            intento=$((intento + 1))

            if [ "$intento" -ge 30 ]; then
                echo "No se pudo conectar a ${DB_HOST:-mariadb}:${DB_PORT:-3306} después de 60 segundos." >&2
                exit 1
            fi

            sleep 2
        done

        php /usr/local/share/tiendaleva/ensure-db.php create

        # Solo el servidor HTTP migra y siembra. Los workers esperan a que
        # `app` esté healthy mediante depends_on.
        case "$*" in
            *"artisan serve"*)
                echo "Ejecutando migraciones..."
                php artisan migrate --force

                if php /usr/local/share/tiendaleva/ensure-db.php is-seeded; then
                    echo "La base ya tiene datos de demostración; se omite el seeder."
                else
                    echo "Cargando planes, cuentas y tienda de demostración..."
                    php artisan db:seed --force
                fi
                ;;
        esac
        ;;
esac

exec "$@"

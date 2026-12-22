<?php

/*
|--------------------------------------------------------------------------
| System Settings Catalog
|--------------------------------------------------------------------------
|
| This catalog drives the "Ajustes del Servidor y Base de Datos" screen and
| the runtime configuration injection performed by SystemSettings.
|
| Each field supports:
| - label: Human readable label.
| - type: text, password, number, email, select.
| - secret: Whether the value must be encrypted at rest and masked in the UI.
| - default: Fallback value used when the database has no stored value.
| - options: Available values for select inputs.
| - config: One or more dot-notation config keys overridden at runtime.
| - help: Extra hint rendered below the input.
|
*/

return [

    'groups' => [

        'prospecting' => [
            'label' => 'Prospectos / Motor de Google Maps',
            'description' => 'Motor propio con Node.js y Chromium instalados en el servidor. No utiliza proveedor ni API Key.',
            'fields' => [
                'SCRAPING_NODE_BINARY' => [
                    'label' => 'Ejecutable de Node.js (22 o superior)', 'type' => 'text', 'default' => env('SCRAPING_NODE_BINARY', 'node'),
                    'help' => 'Nombre en PATH o ruta absoluta del ejecutable, sin argumentos.',
                ],
                'SCRAPING_CHROME_BINARY' => [
                    'label' => 'Ejecutable de Chrome / Chromium', 'type' => 'text', 'default' => env('SCRAPING_CHROME_BINARY', ''),
                    'help' => 'Ruta absoluta del ejecutable, sin argumentos. Vacío intenta detectar la instalación.',
                ],
            ],
        ],

        'queue' => [
            'label' => 'Colas de trabajo',
            'description' => 'Conexión predeterminada, nombres de cola y tiempo de reserva de los trabajos.',
            'fields' => [
                'QUEUE_CONNECTION' => [
                    'label' => 'Conexión de colas', 'type' => 'select', 'default' => env('QUEUE_CONNECTION', 'database'),
                    'options' => ['redis' => 'Redis', 'database' => 'Base de datos', 'sync' => 'Sincrónica'],
                    'config' => ['queue.default'],
                    'help' => 'Redis y base de datos requieren un worker activo. Sincrónica ejecuta los trabajos en la misma petición.',
                ],
                'DB_QUEUE_RETRY_AFTER' => [
                    'label' => 'Reserva de trabajos en base de datos (segundos)', 'type' => 'number', 'default' => env('DB_QUEUE_RETRY_AFTER', 90),
                    'config' => ['queue.connections.database.retry_after'], 'cast' => 'int',
                    'help' => 'Debe superar el timeout del worker. El motor de Prospectos requiere al menos 300 segundos.',
                ],
                'REDIS_QUEUE_RETRY_AFTER' => [
                    'label' => 'Reserva de trabajos en Redis (segundos)', 'type' => 'number', 'default' => env('REDIS_QUEUE_RETRY_AFTER', 90),
                    'config' => ['queue.connections.redis.retry_after'], 'cast' => 'int',
                    'help' => 'Debe superar el timeout del worker. El motor de Prospectos requiere al menos 300 segundos.',
                ],
                'REDIS_QUEUE' => [
                    'label' => 'Nombre de la cola Redis', 'type' => 'text', 'default' => env('REDIS_QUEUE', 'default'),
                    'config' => ['queue.connections.redis.queue'],
                ],
                'DB_QUEUE' => [
                    'label' => 'Nombre de la cola en base de datos', 'type' => 'text', 'default' => env('DB_QUEUE', 'default'),
                    'config' => ['queue.connections.database.queue'],
                ],
            ],
        ],

        'app' => [
            'label' => 'Aplicación / Google Maps',
            'description' => 'Nombre de la aplicación y credenciales de Google Maps.',
            'fields' => [
                'VITE_APP_NAME' => [
                    'label' => 'Nombre de la aplicación',
                    'type' => 'text',
                    'default' => env('VITE_APP_NAME', env('APP_NAME', 'Laravel')),
                    'config' => [
                        'app.name',
                        'services.frontend.app_name',
                    ],
                    'help' => 'También se usa como nombre visible en el panel.',
                ],
                'VITE_GOOGLE_MAPS_API_KEY' => [
                    'label' => 'Clave de Google Maps',
                    'type' => 'password',
                    'secret' => true,
                    'config' => ['services.frontend.google_maps_api_key'],
                    'help' => 'Restringe la clave por sitio web y habilita Maps JavaScript API y Geocoding API en Google Cloud.',
                ],
            ],
        ],

        'mail' => [
            'label' => 'Correo (Mail)',
            'description' => 'Servidor SMTP usado para notificaciones, facturas y recuperación de contraseña.',
            'fields' => [
                'MAIL_MAILER' => [
                    'label' => 'Driver de correo',
                    'type' => 'select',
                    'options' => [
                        'smtp' => 'SMTP',
                        'log' => 'Log',
                        'array' => 'Array',
                        'sendmail' => 'Sendmail',
                        'ses' => 'Amazon SES',
                        'postmark' => 'Postmark',
                        'resend' => 'Resend',
                        'mailgun' => 'Mailgun',
                        'failover' => 'Failover',
                        'roundrobin' => 'Round Robin',
                    ],
                    'default' => env('MAIL_MAILER', 'log'),
                    'config' => ['mail.default'],
                ],
                'MAIL_HOST' => [
                    'label' => 'Host SMTP',
                    'type' => 'text',
                    'default' => env('MAIL_HOST'),
                    'config' => ['mail.mailers.smtp.host'],
                ],
                'MAIL_SCHEME' => [
                    'label' => 'Esquema SMTP',
                    'type' => 'text',
                    'default' => env('MAIL_SCHEME'),
                    'config' => ['mail.mailers.smtp.scheme'],
                ],
                'MAIL_PORT' => [
                    'label' => 'Puerto SMTP',
                    'type' => 'number',
                    'default' => env('MAIL_PORT', 2525),
                    'config' => ['mail.mailers.smtp.port'],
                ],
                'MAIL_USERNAME' => [
                    'label' => 'Usuario SMTP',
                    'type' => 'text',
                    'default' => env('MAIL_USERNAME'),
                    'config' => ['mail.mailers.smtp.username'],
                ],
                'MAIL_PASSWORD' => [
                    'label' => 'Contraseña SMTP',
                    'type' => 'password',
                    'secret' => true,
                    'config' => ['mail.mailers.smtp.password'],
                ],
                'MAIL_FROM_ADDRESS' => [
                    'label' => 'Correo remitente',
                    'type' => 'email',
                    'default' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                    'config' => ['mail.from.address'],
                ],
                'MAIL_FROM_NAME' => [
                    'label' => 'Nombre remitente',
                    'type' => 'text',
                    'default' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
                    'config' => ['mail.from.name'],
                ],
            ],
        ],

        'redis' => [
            'label' => 'Redis',
            'description' => 'Conexión usada por caché, colas y locks.',
            'fields' => [
                'REDIS_CLIENT' => [
                    'label' => 'Cliente Redis',
                    'type' => 'select',
                    'options' => [
                        'phpredis' => 'phpredis',
                        'predis' => 'predis',
                    ],
                    'default' => env('REDIS_CLIENT', 'phpredis'),
                    'config' => ['database.redis.client'],
                ],
                'REDIS_HOST' => [
                    'label' => 'Host Redis',
                    'type' => 'text',
                    'default' => env('REDIS_HOST', '127.0.0.1'),
                    'config' => [
                        'database.redis.default.host',
                        'database.redis.cache.host',
                        'reverb.servers.reverb.scaling.server.host',
                    ],
                ],
                'REDIS_USERNAME' => [
                    'label' => 'Usuario Redis (ACL)', 'type' => 'text', 'default' => env('REDIS_USERNAME'),
                    'config' => ['database.redis.default.username', 'database.redis.cache.username', 'reverb.servers.reverb.scaling.server.username'],
                ],
                'REDIS_SCHEME' => [
                    'label' => 'Transporte Redis', 'type' => 'select',
                    'options' => ['tcp' => 'TCP', 'tls' => 'TLS'],
                    'config' => ['database.redis.default.scheme', 'database.redis.cache.scheme', 'reverb.servers.reverb.scaling.server.scheme'],
                ],
                'REDIS_PASSWORD' => [
                    'label' => 'Contraseña Redis',
                    'type' => 'password',
                    'secret' => true,
                    'config' => [
                        'database.redis.default.password',
                        'database.redis.cache.password',
                        'reverb.servers.reverb.scaling.server.password',
                    ],
                ],
                'REDIS_DB' => [
                    'label' => 'Base Redis para la conexión principal', 'type' => 'number', 'min' => 0,
                    'default' => env('REDIS_DB', 0),
                    'config' => ['database.redis.default.database', 'reverb.servers.reverb.scaling.server.database'],
                ],
                'REDIS_CACHE_DB' => [
                    'label' => 'Base Redis para caché', 'type' => 'number', 'min' => 0,
                    'default' => env('REDIS_CACHE_DB', 1), 'config' => ['database.redis.cache.database'],
                ],
                'REDIS_PORT' => [
                    'label' => 'Puerto Redis',
                    'type' => 'number',
                    'default' => env('REDIS_PORT', 6379),
                    'config' => [
                        'database.redis.default.port',
                        'database.redis.cache.port',
                        'reverb.servers.reverb.scaling.server.port',
                    ],
                ],
            ],
        ],

        'reverb' => [
            'label' => 'Reverb (WebSockets)',
            'description' => 'Servidor de broadcasting en tiempo real.',
            'fields' => [
                'BROADCAST_CONNECTION' => [
                    'label' => 'Conexión de broadcasting',
                    'type' => 'select',
                    'options' => [
                        'reverb' => 'Reverb',
                        'log' => 'Log',
                        'null' => 'Null',
                        'pusher' => 'Pusher',
                        'redis' => 'Redis',
                        'ably' => 'Ably',
                    ],
                    'default' => env('BROADCAST_CONNECTION', 'null'),
                    'config' => ['broadcasting.default'],
                ],
                'REVERB_APP_ID' => [
                    'label' => 'Reverb App ID',
                    'type' => 'text',
                    'default' => env('REVERB_APP_ID'),
                    'config' => [
                        'broadcasting.connections.reverb.app_id',
                        'reverb.apps.apps.0.app_id',
                    ],
                ],
                'REVERB_APP_KEY' => [
                    'label' => 'Reverb App Key',
                    'type' => 'text',
                    'default' => env('REVERB_APP_KEY'),
                    'config' => [
                        'broadcasting.connections.reverb.key',
                        'reverb.apps.apps.0.key',
                    ],
                    'help' => 'Esta clave se expone al cliente; no es un secreto.',
                ],
                'REVERB_APP_SECRET' => [
                    'label' => 'Reverb App Secret',
                    'type' => 'password',
                    'secret' => true,
                    'config' => [
                        'broadcasting.connections.reverb.secret',
                        'reverb.apps.apps.0.secret',
                    ],
                ],
                'REVERB_HOST' => [
                    'label' => 'Host Reverb',
                    'type' => 'text',
                    'default' => env('REVERB_HOST'),
                    'config' => [
                        'broadcasting.connections.reverb.options.host',
                        'reverb.apps.apps.0.options.host',
                        'reverb.servers.reverb.hostname',
                    ],
                ],
                'REVERB_PORT' => [
                    'label' => 'Puerto Reverb',
                    'type' => 'number',
                    'default' => env('REVERB_PORT', 443),
                    'config' => [
                        'broadcasting.connections.reverb.options.port',
                        'reverb.apps.apps.0.options.port',
                    ],
                ],
                'REVERB_SCHEME' => [
                    'label' => 'Esquema Reverb',
                    'type' => 'select',
                    'options' => [
                        'https' => 'https',
                        'http' => 'http',
                    ],
                    'default' => env('REVERB_SCHEME', 'https'),
                    'config' => [
                        'broadcasting.connections.reverb.options.scheme',
                        'reverb.apps.apps.0.options.scheme',
                    ],
                ],
                'REVERB_SERVER_HOST' => [
                    'label' => 'Host de escucha del servidor',
                    'type' => 'text',
                    'default' => env('REVERB_SERVER_HOST', '0.0.0.0'),
                    'config' => ['reverb.servers.reverb.host'],
                    'help' => 'Requiere reiniciar el proceso de Reverb para aplicar el cambio.',
                ],
                'REVERB_SERVER_PORT' => [
                    'label' => 'Puerto de escucha del servidor',
                    'type' => 'number',
                    'default' => env('REVERB_SERVER_PORT', 8080),
                    'config' => ['reverb.servers.reverb.port'],
                    'help' => 'Requiere reiniciar el proceso de Reverb para aplicar el cambio.',
                ],
                'REVERB_SCALING_ENABLED' => [
                    'label' => 'Escalado de Reverb con Redis', 'type' => 'select',
                    'options' => ['true' => 'Activado', 'false' => 'Desactivado'],
                    'default' => env('REVERB_SCALING_ENABLED', false) ? 'true' : 'false',
                    'config' => ['reverb.servers.reverb.scaling.enabled'], 'cast' => 'boolean',
                ],
                'REVERB_SCALING_CHANNEL' => [
                    'label' => 'Canal de escalado de Reverb', 'type' => 'text', 'default' => env('REVERB_SCALING_CHANNEL', 'reverb'),
                    'config' => ['reverb.servers.reverb.scaling.channel'],
                ],
                'REVERB_ALLOWED_ORIGINS' => [
                    'label' => 'Orígenes permitidos',
                    'type' => 'text',
                    'default' => env('REVERB_ALLOWED_ORIGINS', '*'),
                    'config' => ['reverb.apps.apps.0.allowed_origins'],
                    'cast' => 'csv',
                    'help' => 'Separa varios dominios con comas. Usa * solo si realmente necesitas permitir cualquier origen.',
                ],
                'REVERB_PUBLIC_HOST' => [
                    'label' => 'Host público de Reverb',
                    'type' => 'text',
                    'default' => env('REVERB_PUBLIC_HOST', env('VITE_REVERB_HOST')),
                    'config' => ['reverb.public.host'],
                ],
                'REVERB_PUBLIC_PORT' => [
                    'label' => 'Puerto público de Reverb',
                    'type' => 'number',
                    'default' => env('REVERB_PUBLIC_PORT', env('VITE_REVERB_PORT', 443)),
                    'config' => ['reverb.public.port'],
                ],
                'REVERB_PUBLIC_SCHEME' => [
                    'label' => 'Esquema público de Reverb',
                    'type' => 'select',
                    'options' => [
                        'https' => 'https',
                        'http' => 'http',
                    ],
                    'default' => env('REVERB_PUBLIC_SCHEME', env('VITE_REVERB_SCHEME', 'https')),
                    'config' => ['reverb.public.scheme'],
                ],
                'VITE_REVERB_APP_KEY' => [
                    'label' => 'Clave Reverb para frontend (Vite)',
                    'type' => 'text',
                    'default' => env('VITE_REVERB_APP_KEY', env('REVERB_APP_KEY')),
                    'config' => ['services.frontend.reverb.key'],
                    'help' => 'Es una clave pública para conectar el navegador con Reverb.',
                ],
                'VITE_REVERB_HOST' => [
                    'label' => 'Host Reverb para frontend (Vite)',
                    'type' => 'text',
                    'default' => env('VITE_REVERB_HOST', env('REVERB_PUBLIC_HOST', env('REVERB_HOST'))),
                    'config' => ['services.frontend.reverb.host'],
                ],
                'VITE_REVERB_PORT' => [
                    'label' => 'Puerto Reverb para frontend (Vite)',
                    'type' => 'number',
                    'default' => env('VITE_REVERB_PORT', env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443))),
                    'config' => ['services.frontend.reverb.port'],
                ],
                'VITE_REVERB_SCHEME' => [
                    'label' => 'Esquema Reverb para frontend (Vite)',
                    'type' => 'select',
                    'options' => [
                        'https' => 'https',
                        'http' => 'http',
                    ],
                    'default' => env('VITE_REVERB_SCHEME', env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https'))),
                    'config' => ['services.frontend.reverb.scheme'],
                ],
            ],
        ],

        'aws' => [
            'label' => 'AWS / Almacenamiento S3',
            'description' => 'Credenciales usadas por el almacenamiento S3 y Amazon SES.',
            'fields' => [
                'AWS_ACCESS_KEY_ID' => [
                    'label' => 'Access Key ID',
                    'type' => 'password',
                    'secret' => true,
                    'config' => [
                        'filesystems.disks.s3.key',
                        'services.ses.key',
                    ],
                ],
                'AWS_SECRET_ACCESS_KEY' => [
                    'label' => 'Secret Access Key',
                    'type' => 'password',
                    'secret' => true,
                    'config' => [
                        'filesystems.disks.s3.secret',
                        'services.ses.secret',
                    ],
                ],
                'AWS_DEFAULT_REGION' => [
                    'label' => 'Región AWS',
                    'type' => 'text',
                    'default' => env('AWS_DEFAULT_REGION', 'us-east-1'),
                    'config' => [
                        'filesystems.disks.s3.region',
                        'services.ses.region',
                    ],
                ],
                'AWS_BUCKET' => [
                    'label' => 'Bucket S3',
                    'type' => 'text',
                    'default' => env('AWS_BUCKET'),
                    'config' => ['filesystems.disks.s3.bucket'],
                ],
                'AWS_USE_PATH_STYLE_ENDPOINT' => [
                    'label' => 'Usar endpoint estilo path',
                    'type' => 'select',
                    'options' => [
                        'true' => 'Sí',
                        'false' => 'No',
                    ],
                    'default' => env('AWS_USE_PATH_STYLE_ENDPOINT', false) ? 'true' : 'false',
                    'config' => ['filesystems.disks.s3.use_path_style_endpoint'],
                    'cast' => 'boolean',
                ],
            ],
        ],

        'pushy' => [
            'label' => 'Pushy / Notificaciones de repartos',
            'description' => 'Avisos de pedidos asignados y del pool, incluso con la APK en segundo plano. Registra en Pushy el paquete Android cl.redcliente.mobile.',
            'fields' => [
                'PUSHY_ENABLED' => [
                    'label' => 'Activar notificaciones push',
                    'type' => 'select',
                    'options' => ['false' => 'Desactivadas', 'true' => 'Activadas'],
                    'default' => env('PUSHY_ENABLED', false) ? 'true' : 'false',
                    'config' => ['services.pushy.enabled'],
                    'cast' => 'boolean',
                ],
                'PUSHY_APP_ID' => [
                    'label' => 'Pushy App ID (opcional)',
                    'type' => 'text',
                    'default' => env('PUSHY_APP_ID'),
                    'config' => ['services.pushy.app_id'],
                    'help' => 'Identificador público de la aplicación en Pushy. Si se deja vacío, se identifica mediante el paquete Android.',
                ],
                'PUSHY_SECRET_API_KEY' => [
                    'label' => 'Pushy Secret API Key',
                    'type' => 'password',
                    'secret' => true,
                    'config' => ['services.pushy.secret_api_key'],
                    'help' => 'Clave de la pestaña API Authentication de Pushy. Se guarda cifrada y nunca se envía a la APK.',
                ],
            ],
        ],

        'pushy_eats' => [
            'label' => 'Pushy / Notificaciones de clientes (Eats)',
            'description' => 'Avisos push de mensajes y cambios de estado para la app cliente aldia_eats. Registra en Pushy el paquete Android cl.aldia.aldia_eats.',
            'fields' => [
                'PUSHY_EATS_ENABLED' => [
                    'label' => 'Activar notificaciones push para clientes',
                    'type' => 'select',
                    'options' => ['false' => 'Desactivadas', 'true' => 'Activadas'],
                    'default' => env('PUSHY_EATS_ENABLED', false) ? 'true' : 'false',
                    'config' => ['services.pushy.eats_enabled'],
                    'cast' => 'boolean',
                ],
                'PUSHY_EATS_SECRET_API_KEY' => [
                    'label' => 'Pushy Secret API Key — APK clientes',
                    'type' => 'password',
                    'secret' => true,
                    'config' => ['services.pushy.eats_secret_api_key'],
                    'help' => 'Clave API Authentication de la app Pushy vinculada al paquete Android cl.aldia.aldia_eats. Se guarda cifrada y nunca se envía a la APK.',
                ],
            ],
        ],

        'openrouter' => [
            'label' => 'OpenRouter / IA',
            'description' => 'Credencial del proveedor OpenRouter.',
            'fields' => [
                'OPENROUTER_API_KEY' => [
                    'label' => 'API Key de OpenRouter',
                    'type' => 'password',
                    'secret' => true,
                    'config' => ['services.openrouter.api_key'],
                ],
            ],
        ],

        'sii' => [
            'label' => 'SII / Facturación electrónica',
            'description' => 'URLs de los servicios del SII para certificación y producción.',
            'fields' => [
                'SII_SEMILLA_URL' => [
                    'label' => 'Certificación — URL de semilla',
                    'type' => 'url',
                    'default' => env('SII_SEMILLA_URL', 'https://maullin.sii.cl/DTEWS/CrSeed.jws'),
                    'config' => ['sii.urls.certificacion.semilla'],
                ],
                'SII_TOKEN_URL' => [
                    'label' => 'Certificación — URL de token',
                    'type' => 'url',
                    'default' => env('SII_TOKEN_URL', 'https://maullin.sii.cl/DTEWS/GetTokenFromSeed.jws'),
                    'config' => ['sii.urls.certificacion.token'],
                ],
                'SII_ENVIO_DTE_URL' => [
                    'label' => 'Certificación — URL de envío DTE',
                    'type' => 'url',
                    'default' => env('SII_ENVIO_DTE_URL', 'https://maullin.sii.cl/cgi_dte/UPL/DTEUpload'),
                    'config' => ['sii.urls.certificacion.envio_dte'],
                ],
                'SII_PROD_SEMILLA_URL' => [
                    'label' => 'Producción — URL de semilla',
                    'type' => 'url',
                    'default' => env('SII_PROD_SEMILLA_URL', 'https://palena.sii.cl/DTEWS/CrSeed.jws'),
                    'config' => ['sii.urls.produccion.semilla'],
                ],
                'SII_PROD_TOKEN_URL' => [
                    'label' => 'Producción — URL de token',
                    'type' => 'url',
                    'default' => env('SII_PROD_TOKEN_URL', 'https://palena.sii.cl/DTEWS/GetTokenFromSeed.jws'),
                    'config' => ['sii.urls.produccion.token'],
                ],
                'SII_PROD_ENVIO_DTE_URL' => [
                    'label' => 'Producción — URL de envío DTE',
                    'type' => 'url',
                    'default' => env('SII_PROD_ENVIO_DTE_URL', 'https://palena.sii.cl/cgi_dte/UPL/DTEUpload'),
                    'config' => ['sii.urls.produccion.envio_dte'],
                ],
            ],
        ],

        'database' => [
            'label' => 'Base de Datos',
            'description' => 'Credenciales de la conexión principal. Se guardan cifradas y se inyectan al arrancar la aplicación.',
            'fields' => [
                'DB_CONNECTION' => [
                    'label' => 'Driver de base de datos',
                    'type' => 'select',
                    'options' => [
                        'mysql' => 'MySQL',
                        'mariadb' => 'MariaDB',
                        'pgsql' => 'PostgreSQL',
                        'sqlsrv' => 'SQL Server',
                        'sqlite' => 'SQLite',
                    ],
                    'default' => env('DB_CONNECTION', 'mysql'),
                ],
                'DB_HOST' => [
                    'label' => 'Host',
                    'type' => 'text',
                    'default' => env('DB_HOST', '127.0.0.1'),
                ],
                'DB_PORT' => [
                    'label' => 'Puerto',
                    'type' => 'number',
                    'default' => env('DB_PORT', 3306),
                ],
                'DB_DATABASE' => [
                    'label' => 'Base de datos',
                    'type' => 'text',
                    'default' => env('DB_DATABASE'),
                ],
                'DB_USERNAME' => [
                    'label' => 'Usuario',
                    'type' => 'text',
                    'default' => env('DB_USERNAME'),
                ],
                'DB_PASSWORD' => [
                    'label' => 'Contraseña',
                    'type' => 'password',
                    'secret' => true,
                ],
            ],
        ],

    ],

];

# Arquitectura de login y configuración Master

## Diagnóstico

- La web autentica correo y contraseña con Fortify y el guard de sesión. Fortify registra rutas de registro, recuperación y 2FA. Sus respuestas web determinan el destino de la navegación.
- Google y Facebook pasan por Socialite en `/auth/{provider}/redirect` y `/auth/{provider}/callback`. `AppServiceProvider` aplica credenciales de `web_settings` sobre `config/services.php`. Telegram tiene un controlador y un widget independientes.
- Android usa `/api/v1/auth/login`, la verificación en dos pasos cuando corresponde y un token Sanctum guardado con Flutter Secure Storage. Su acceso social abre el navegador del sistema, inicia en `/shop/auth/{provider}`, recibe un código temporal en `cl.redcliente.shop://auth` y lo canjea en `/api/v1/auth/shop/exchange`. El servidor vincula el código al verificador del APK y lo consume una sola vez. El retorno necesita las rutas Laravel desplegadas y el esquema registrado en Android. En la versión previa, el callback móvil también iniciaba una sesión web, y la elección del callback y la disponibilidad de los proveedores estaban fijadas en el código.
- El rol utilizado en Spatie es `Master` y distingue mayúsculas. `settings` ya tiene una clave única y un modelo que cifra las filas marcadas como sensibles. `/api/v1/app/config` pertenece a la app de repartidores.

## Diseño

La web conserva su sesión Fortify. Los dos clientes comparten las credenciales web de Google/Facebook y la resolución de la identidad en Laravel. El flujo móvil consume esa identidad antes de llamar a `Auth::login()` y usa el mismo servicio que emite tokens por contraseña. El navegador recibe un código temporal y nunca un token Sanctum. Si se cambia a App Links, el dominio debe servir `/.well-known/assetlinks.json` con el paquete y la huella SHA-256 de firma, y hace falta un APK con el intent filter HTTPS verificado.

Para el flujo actual, configura un cliente OAuth de tipo aplicación web en Google y Facebook Login web en Meta. Registra las URL HTTPS exactas del backend, como `https://redcliente.cl/auth/google/callback` y `https://redcliente.cl/auth/facebook/callback`. Los secretos quedan en Laravel. El paquete Android actual es `cl.aldia.aldia_eats`. Google exige paquete y SHA-1 de cada firma para un SDK Android nativo. Meta exige paquete, actividad y key hash Base64 (SHA-1 binario) de las firmas de depuración y publicación para su SDK Android. Si se usa Play App Signing, incluye la firma efectiva de Play. Estas huellas se pueden registrar como referencia y no son necesarias en el flujo web actual. El SDK nativo requeriría código y validación propios antes de habilitarse.

Referencias oficiales [Google OAuth web](https://developers.google.com/identity/protocols/oauth2/web-server), [Meta Android](https://developers.facebook.com/docs/facebook-login/android/v2.2), [Laravel Socialite](https://laravel.com/docs/12.x/socialite) y [Sanctum](https://laravel.com/docs/12.x/sanctum).

## Inventario

| Grupo | Claves | Fuente, tipo y exposición |
|---|---|---|
| Web Social | `google_client_id`, `google_client_secret`, `google_redirect_uri`, `google_enabled` | ID y URI string; flag boolean. Se aplican en runtime. Secreto cifrado; el bootstrap solo entrega el estado efectivo. Environment de respaldo `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, con compatibilidad para ajustes web existentes. |
| Web Social | `facebook_client_id`, `facebook_client_secret`, `facebook_redirect_uri`, `facebook_enabled` | Igual que Google; respaldo `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET`, `FACEBOOK_REDIRECT_URI`. |
| Registro | `registration_open` | Boolean de runtime. Controla nuevas cuentas mediante registro y login social. Público como estado. |
| Retorno móvil | `mobile_callback_uri`, `mobile_redirect_allowlist`, `mobile_auth_mode` | URI string, lista JSON de URI exactas y modo string. Públicos. La lista efectiva se cruza con retornos soportados por el APK, sin aceptar una URL de retorno enviada por el usuario. Modo actual `web_oauth`. |
| Referencia Android | `google_sha1_debug`, `google_sha1_release`, `facebook_key_hash_debug`, `facebook_key_hash_release` | Strings de referencia para Master. No forman parte del bootstrap. |
| Token móvil | `mobile_token_minutes` | Entero de runtime. Emisión móvil por dispositivo, con respaldo `SANCTUM_EXPIRATION_MINUTES`. La expiración global de Sanctum sigue siendo el techo y los tokens emitidos conservan su caducidad. |
| API | `API_BASE_URL`, `api_base_url`, `request_timeout_seconds`, `request_retries` | Dirección de arranque compilada en `config/env.json`, dirección efectiva informativa en bootstrap del mismo origen, timeout y reintentos enteros. Los reintentos automáticos se limitan a lecturas. Nunca se reenvía el token a un origen arbitrario. |
| Versiones | `min_app_version`, `latest_app_version`, `apk_update_url` | Strings públicos. La app bloquea versiones inferiores a la mínima y puede informar de una actualización recomendada. |
| Operación | `maintenance_enabled`, `maintenance_message`, `mobile_social_enabled`, `scanner_enabled`, `push_enabled` | Booleanos y string seguro para el bootstrap. Escáner y push describen capacidades y no incorporan un escáner o Firebase al APK. Credenciales Firebase de servidor, cuando se incorporen, deben permanecer cifradas y fuera del bootstrap. |
| Infraestructura | `APP_KEY`, `APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, `SANCTUM_TOKEN_PREFIX` | Configuración de despliegue. `APP_KEY` es secreto de infraestructura; los demás valores no requieren edición móvil ni exposición al bootstrap. |

## Implementación prevista

1. Crear un registro de ajustes tipados y una clase de persistencia sobre `Setting` con caché, invalidación y auditoría por claves modificadas.
2. Agregar una vista administrativa para Master, validar sus cambios mediante Form Request, y registrar las rutas de lectura, escritura, validación y bootstrap.
3. Integrar la configuración efectiva en Socialite, Fortify y la emisión de tokens móviles. Mantener el contrato actual de repartidores.
4. Consumir el bootstrap desde Flutter y aplicar mantenimiento, versión, disponibilidad social y parámetros HTTP.
5. Verificar autorización, cifrado, proyección pública, login existente, rutas y compilación de Flutter antes de publicar.

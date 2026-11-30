# Bodega TI

Sistema de bodega de insumos de impresión (papel, tintas, tóner, opalina) para la unidad a cargo de la bodega
de una institución. El nombre de la institución, su sigla, la unidad, la ciudad y el logo se configuran al instalar
(ver la sección de configuración).

- Registro de **entradas** (acta de recepción) y **salidas** a centros de costo (acta de entrega), con folio correlativo por año.
- Actas en PDF, carga del acta firmada escaneada y anulación con motivo.
- **Kardex** por producto y por centro de costo, **alertas** de stock mínimo, **reportes** de consumo y proyección.
- **Informe mensual** para jefatura (pantalla, PDF y Excel), con consumo por departamento y movimiento de stock.
- **Solicitudes de insumos** (folio `SO-AAAA-NNNN`): cada persona pide para sus centros de costo autorizados, la bodega
  aprueba (total o parcial) y despacha con actas de entrega asociadas; aparecen en el kardex y en el informe mensual.
- Usuarios con roles: **Administrador**, **Bodeguero**, **Consulta** y **Solicitante**.

Hecho con Laravel 13, PHP 8.4 y MySQL/MariaDB.

---

## 1. Requisitos

| Programa | Versión | Nota |
|---|---|---|
| PHP | 8.3 o superior (recomendado 8.4) | Extensiones: `pdo_mysql`, `mbstring`, `gd`, `zip`, `xml`, `dom`, `fileinfo`, `intl` |
| MySQL o MariaDB | MySQL 8 / MariaDB 10.4 o superior | En Windows sirve el de **XAMPP** |
| Composer | 2.x | https://getcomposer.org |
| Node.js y npm | Node 20 o superior | Solo para compilar los estilos al instalar o actualizar |
| Git | cualquiera | Para descargar el proyecto |

En **XAMPP** (Windows), verifique que en `php.ini` estén activas (sin `;` al inicio) las líneas
`extension=gd`, `extension=zip`, `extension=intl` y `extension=pdo_mysql`.

---

## 2. Instalación desde cero

> 📘 **Manual detallado paso a paso** (instalación de XAMPP, Composer, Node y Git, verificación final y solución de
> problemas frecuentes): [`docs/INSTALACION.md`](docs/INSTALACION.md). Esta sección es el resumen.

La instalación deja la base de datos **vacía**: sin categorías, productos, departamentos ni centros de costo.
Lo único que se crea es el **usuario administrador**; todo lo demás se ingresa desde el sistema.

```bash
# 1) Descargar el proyecto
git clone <URL-del-repositorio> bodega-ti
cd bodega-ti

# 2) Dependencias de PHP
composer install

# 3) Configuración
cp .env.example .env          # En Windows (cmd): copy .env.example .env
php artisan key:generate
```

Edite el archivo **`.env`**. Variables que debe revisar:

**Siempre** (en toda instalación):

| Variable | Qué poner | Ejemplo |
|---|---|---|
| `APP_NAME` | Nombre del sistema (pestaña del navegador) | `"Bodega TI"` |
| `APP_URL` | Dirección con que se abre el sistema | `http://localhost:8000` o `https://bodega.su-dominio.cl` |
| `APP_KEY` | No se escribe a mano: la genera `php artisan key:generate` | — |
| `DB_DATABASE` | Nombre de la base de datos | `bodega_ti` |
| `DB_USERNAME` / `DB_PASSWORD` | Usuario y clave de MySQL | En XAMPP: `root` y clave vacía |
| `BODEGA_INSTITUCION` | Nombre completo de la institución (encabezado de actas e informes) | `"Municipalidad de Ejemplo"` |
| `BODEGA_SIGLA` | Sigla (menú, pie de las actas, Excel) | `MUNIEJ` |
| `BODEGA_UNIDAD` | Unidad a cargo de la bodega (actas y firmas) | `"Unidad de Informática"` |
| `BODEGA_CIUDAD` | Ciudad del texto de las actas ("En …, con fecha …") | `Santiago` |
| `BODEGA_LOGO` | Ruta del logo dentro de `public/` | `img/logos/logo.png` |

**En producción** (servidor que usarán otras personas), además:

| Variable | Valor | Por qué |
|---|---|---|
| `APP_ENV` | `production` | Modo de producción |
| `APP_DEBUG` | `false` | Si queda en `true`, ante un error se muestra el código y las consultas a cualquiera |
| `LOG_LEVEL` | `warning` | El registro guarda solo advertencias y errores |
| `SESSION_SECURE_COOKIE` | `true` | Solo si el sistema se abre con **https** |
| `SESSION_ENCRYPT` | `true` | Cifra los datos de la sesión |
| `DB_USERNAME` / `DB_PASSWORD` | Un usuario propio con clave | No usar `root` sin clave en un servidor |

**Logo:** el logo no viene incluido. Copie el de su institución (PNG con fondo transparente) en
`public/img/logos/logo.png`, o en otra ruta dentro de `public/` indicada en `BODEGA_LOGO`. Si no hay logo, el menú
muestra la sigla y las actas salen sin logo. Opcional: un segundo logo en `public/img/logos/logo-secundario.png`.

Después de cambiar el `.env` en un sistema ya iniciado, ejecute `php artisan config:clear`
(o `php artisan optimize` en producción) para que tome los valores nuevos.

Cree la base de datos (en phpMyAdmin o en la consola de MySQL):

```sql
CREATE DATABASE bodega_ti CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Continúe con:

```bash
# 4) Tablas
php artisan migrate

# 5) Estilos y scripts de la interfaz
npm install
npm run build

# 6) Usuario administrador (pregunta nombre, correo, RUT, cargo y contraseña)
php artisan bodega:crear-admin

# 7) Iniciar el sistema
php artisan serve --host=0.0.0.0 --port=8000
```

Abra **http://localhost:8000** (o `http://IP-del-equipo:8000` desde otro computador de la red) e inicie sesión
con el correo y la contraseña del administrador.

> Si otro equipo de la red no puede entrar, abra el puerto 8000 en el Firewall de Windows (PowerShell como administrador):
> `New-NetFirewallRule -DisplayName "Bodega TI (puerto 8000)" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private`

### Primeros pasos en el sistema

1. **Perfil**: complete su RUT y cargo (aparecen en las firmas de las actas).
2. **Mantenedores → Usuarios**: cree las cuentas de las demás personas (el registro público está cerrado).
3. **Mantenedores**, en este orden: **Categorías** → **Departamentos** → **Centros de costo** → **Productos**
   (con su stock mínimo) → **Proveedores** y **Receptores** (opcionales; los receptores también se crean al registrar una entrega).
4. **Entradas**: registre el stock inicial (tipo de documento "Inventario inicial") y luego las compras.
5. **Salidas**: entregas a los centros de costo.

### Logo

El logo no se incluye en el repositorio: cada instalación copia el suyo en `public/img/logos/logo.png`
(o en la ruta indicada en `BODEGA_LOGO`). Ver la tabla de variables del punto 2.

---

## 3. Conceptos y reglas importantes

- **Departamento** (Salud, Casa Central…) agrupa **centros de costo** (Cesfam Norte, Finanzas…), que son los que reciben insumos.
- **El stock nunca se edita a mano**: solo cambia con entradas, salidas y anulaciones, y todo queda en el kardex.
- **La fecha y hora de las actas las pone el sistema** al guardar. El folio cambia de año solo (`AR-2027-0001`).
  Mantenga la **hora automática** de Windows activada en el equipo donde corre el sistema.
- **Un acta no se edita**: si tiene un error se **anula** (con motivo) y se registra de nuevo. Las actas de meses
  anteriores solo las puede anular un Administrador; la anulación se informa en el mes en que se hace, así el
  informe mensual de un mes ya enviado no cambia.
- Lo que tiene historial no se elimina: se **desactiva** (productos, centros de costo, usuarios, etc.).

| Rol | Puede |
|---|---|
| Administrador | Todo lo del bodeguero, más usuarios, mantenedores (catálogos), reportes e informe mensual, y anular actas de meses anteriores |
| Bodeguero | Registrar entradas y salidas, aprobar y despachar solicitudes, subir actas firmadas, anular actas del mes |
| Consulta | Solo ver: Inicio, actas, solicitudes, kardex y alertas |
| Solicitante | Solo pedir insumos para sus centros de costo autorizados y ver el estado de sus solicitudes (no ve stock) |

- Contraseñas: mínimo **10 caracteres, con letras y números**. No hay "¿Olvidó su contraseña?": la restablece
  un administrador en *Usuarios*.

---

## 4. Uso en producción (recomendado)

`php artisan serve` sirve para empezar, pero se detiene si se cierra la ventana o se reinicia el equipo.
Para uso diario:

1. En `.env`, las variables de **producción** de la tabla del punto 2 (`APP_ENV=production`, `APP_DEBUG=false`,
   `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` con https, `SESSION_ENCRYPT=true`, usuario de MySQL con clave)
   y `APP_URL` con la dirección real del servidor.
2. Optimizar: `php artisan optimize`
3. Servir con **Apache** (XAMPP) apuntando a la carpeta **`public`** del proyecto. Ejemplo de VirtualHost
   (`C:\xampp\apache\conf\extra\httpd-vhosts.conf`):

   ```apache
   <VirtualHost *:80>
       ServerName bodega-ti
       DocumentRoot "C:/ruta/bodega-ti/public"
       <Directory "C:/ruta/bodega-ti/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
4. Configure XAMPP (Apache y MySQL) para que **inicien con Windows**.
5. Las carpetas `storage` y `bootstrap/cache` deben tener permiso de escritura.

---

## 5. Respaldos

Lo que hay que respaldar (no está en git):

| Qué | Dónde |
|---|---|
| Base de datos | MySQL, base `bodega_ti` |
| Actas firmadas escaneadas | `storage/app/private/actas-firmadas/` |
| Configuración | archivo `.env` |

Respaldo de la base (XAMPP en Windows):

```bash
C:\xampp\mysql\bin\mysqldump.exe -u root bodega_ti > respaldo_bodega_ti_AAAAMMDD.sql
```

Se recomienda programarlo a diario con el **Programador de tareas de Windows** y guardar una copia fuera del equipo.

---

## 6. Trasladar el sistema a otro equipo CON sus datos

1. En el equipo nuevo, siga la **Instalación desde cero** (pasos 1 a 5), **sin** ejecutar `bodega:crear-admin`.
2. Restaure la base: `mysql -u root bodega_ti < respaldo_bodega_ti_AAAAMMDD.sql`
3. Copie la carpeta `storage/app/private/actas-firmadas/` del equipo anterior.
4. Ejecute `php artisan migrate` (por si la versión nueva trae cambios) e inicie el sistema.

Los usuarios y contraseñas vienen en el respaldo.

---

## 7. Actualizar a una versión nueva

```bash
git pull
composer install
php artisan migrate
npm install
npm run build
php artisan optimize:clear     # en producción, luego: php artisan optimize
```

Haga un respaldo de la base antes de actualizar.

---

## 8. Mantenimiento

- **Se perdió el acceso de administrador**: `php artisan bodega:crear-admin` crea otro administrador.
- **Pruebas automáticas**: `php artisan test` (usan una base temporal en memoria; no tocan los datos reales).
- **Datos de ejemplo** (solo para probar, nunca en la base real): `php artisan db:seed --class=CatalogoInicialSeeder`.
- **Nota técnica**: en el código, los *Departamentos* son la tabla `areas` (modelo `Area`) y los *Centros de costo*
  son la tabla `departamentos` (modelo `Departamento`). Ver `CLAUDE.md`.

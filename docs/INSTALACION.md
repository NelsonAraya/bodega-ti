# Manual de instalación en limpio · Bodega TI

Este manual explica cómo instalar el sistema **desde cero** en un computador con **Windows**, usando XAMPP.
Al terminar, el sistema queda **vacío** (sin categorías, productos, departamentos ni centros de costo) y con
**un usuario administrador**, listo para empezar a cargar datos.

Tiempo estimado: 30 a 45 minutos.

---

## Resumen rápido (para quien ya tiene todo instalado)

```bat
git clone <URL-del-repositorio> C:\sistemas\bodega-ti
cd C:\sistemas\bodega-ti
composer install
copy .env.example .env
php artisan key:generate
:: editar .env: DB_*, APP_URL y datos de la institución BODEGA_* (tabla del Paso 4)
:: copiar el logo de la institución en public\img\logos\logo.png
:: crear la base "bodega_ti" en phpMyAdmin (utf8mb4_unicode_ci)
php artisan migrate
npm install
npm run build
php artisan bodega:crear-admin
php artisan serve --host=0.0.0.0 --port=8000
```

Abrir **http://localhost:8000**.

---

## Paso 1. Instalar los programas necesarios

Instálelos en este orden. Si alguno ya está instalado, verifique la versión con el comando indicado.

### 1.1 XAMPP (PHP + MySQL + Apache)

1. Descargue XAMPP desde https://www.apachefriends.org con **PHP 8.3 o superior** (recomendado 8.4).
2. Instálelo en `C:\xampp` (la ruta por defecto).
3. Abra el **XAMPP Control Panel** y presione **Start** en **MySQL** (y en **Apache** si lo usará después).

Para que el comando `php` funcione en cualquier consola, agregue `C:\xampp\php` al **PATH** de Windows:
*Inicio → "Editar las variables de entorno del sistema" → Variables de entorno → Path → Editar → Nuevo →*
`C:\xampp\php` → Aceptar. Cierre y vuelva a abrir la consola.

Verificar (en una consola nueva, `cmd` o PowerShell):

```bat
php -v
```

Debe mostrar `PHP 8.3.x` o `PHP 8.4.x`.

### 1.2 Activar extensiones de PHP

Abra `C:\xampp\php\php.ini` con el Bloc de notas (como administrador) y verifique que estas líneas **no**
tengan `;` al inicio (si lo tienen, bórrelo):

```ini
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=pdo_sqlite
extension=zip
```

Guarde el archivo y reinicie Apache en XAMPP (si estaba iniciado). Verificar:

```bat
php -m
```

En la lista deben aparecer `gd`, `intl`, `pdo_mysql`, `zip` y `mbstring`.

> Para qué sirven: `gd` (logo en los PDF), `zip` (Excel), `intl` (fechas en español), `pdo_mysql` (base de datos),
> `pdo_sqlite` (solo para las pruebas automáticas).

### 1.3 Composer (dependencias de PHP)

1. Descargue el instalador desde https://getcomposer.org/download/ (`Composer-Setup.exe`).
2. Cuando pregunte por PHP, indique `C:\xampp\php\php.exe`.

Verificar: `composer --version` (versión 2.x).

### 1.4 Node.js (para compilar la interfaz)

1. Descargue la versión **LTS** desde https://nodejs.org (20 o superior).
2. Instálela con las opciones por defecto.

Verificar: `node -v` y `npm -v`.

### 1.5 Git

1. Descargue desde https://git-scm.com/download/win e instálelo con las opciones por defecto.

Verificar: `git --version`.

---

## Paso 2. Descargar el sistema

Elija una carpeta para el sistema (por ejemplo `C:\sistemas`) y, en una consola:

```bat
mkdir C:\sistemas
cd C:\sistemas
git clone <URL-del-repositorio> bodega-ti
cd bodega-ti
```

Si el repositorio es privado, Git pedirá iniciar sesión con la cuenta que tiene acceso.

> **Todos los comandos siguientes se ejecutan dentro de la carpeta `C:\sistemas\bodega-ti`.**

---

## Paso 3. Instalar las dependencias de PHP

```bat
composer install
```

Tarda unos minutos la primera vez. Debe terminar sin errores en rojo.
Si dice que falta una extensión (`ext-gd`, `ext-zip`, `ext-intl`…), vuelva al **Paso 1.2**.

---

## Paso 4. Configurar el sistema (archivo `.env`)

```bat
copy .env.example .env
php artisan key:generate
```

Abra el archivo **`.env`** con el Bloc de notas y cambie estas variables:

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

- En XAMPP, el usuario de MySQL es `root` **sin contraseña** por defecto (deje `DB_PASSWORD=` vacío).
  Si su MySQL tiene contraseña, escríbala ahí.
- **No** suba el archivo `.env` a git (ya está excluido): contiene la clave del sistema y la contraseña de la base.

---

## Paso 5. Crear la base de datos

Con MySQL iniciado en XAMPP, abra **http://localhost/phpmyadmin** → pestaña **SQL** → pegue y ejecute:

```sql
CREATE DATABASE bodega_ti CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

(O por consola: `C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE bodega_ti CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"`)

---

## Paso 6. Crear las tablas

```bat
php artisan migrate
```

Debe listar varias líneas terminadas en `DONE`. Las tablas quedan **vacías**: no se cargan datos de ejemplo.

---

## Paso 7. Compilar la interfaz

```bat
npm install
npm run build
```

Debe terminar con `✓ built in ...`.

---

## Paso 8. Crear el usuario administrador

```bat
php artisan bodega:crear-admin
```

El comando pregunta:

| Pregunta | Ejemplo | Nota |
|---|---|---|
| Nombre completo | Juan Pérez | Aparece en las actas |
| Correo | jperez@institucion.cl | Con este correo se inicia sesión |
| RUT (opcional) | 12.345.678-9 | Se valida el dígito verificador |
| Cargo (opcional) | Encargado de Informática | Aparece en las actas |
| Contraseña | (mínimo 10 caracteres, con letras y números) | Se pide dos veces |

Debe responder: `Administrador creado: ... Ya puede iniciar sesión.`

Los demás usuarios **no** se crean así: los crea el administrador desde el sistema
(*Mantenedores → Usuarios*), porque el registro público está cerrado.

---

## Paso 9. Iniciar el sistema

```bat
php artisan serve --host=0.0.0.0 --port=8000
```

Deje esa ventana **abierta** (si se cierra, el sistema se detiene). Luego:

- En el mismo equipo: **http://localhost:8000**
- Desde otro computador de la red: **http://IP-del-equipo:8000** (la IP se ve con el comando `ipconfig`).

Si otro equipo no puede entrar, abra el puerto en el Firewall (PowerShell **como administrador**):

```powershell
New-NetFirewallRule -DisplayName "Bodega TI (puerto 8000)" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private
```

Para que el sistema funcione siempre (sin ventana abierta y al reiniciar el equipo), vea
**"Uso en producción"** en el `README.md` (Apache de XAMPP).

---

## Paso 10. Verificación final

Marque cada punto:

- [ ] La página de inicio de sesión se ve con el logo, el estilo y la sigla y unidad de su institución (no como texto plano).
- [ ] Inicia sesión con el correo y la contraseña del administrador.
- [ ] En el menú, junto a su nombre, dice **Administrador**.
- [ ] *Mantenedores → Productos* y *Centros de costo* aparecen **vacíos**.
- [ ] *Reportes → Informe mensual → Ver / imprimir PDF* abre un PDF con el logo.
- [ ] (Opcional) `php artisan test` termina con todas las pruebas en verde.

---

## Paso 11. Primeros pasos en el sistema

1. **Perfil** (menú de su nombre): complete RUT y cargo si no los ingresó.
2. **Mantenedores → Usuarios**: cree las cuentas de las personas que usarán el sistema y elija su rol
   (Administrador, Bodeguero, Consulta o Solicitante). A cada **Solicitante** márquele los centros de costo
   para los que puede pedir (hágalo después de cargar los centros de costo del punto 3).
3. Cargue los catálogos **en este orden**:
   1. **Categorías** (Papel, Tinta, Tóner…)
   2. **Departamentos** (Salud, Casa Central…)
   3. **Centros de costo** (Cesfam Norte, Finanzas…), cada uno con su departamento
   4. **Productos**, con su stock mínimo
   5. **Proveedores** y **Receptores** (opcionales)
4. **Entradas**: registre el stock inicial (tipo de documento *Inventario inicial*). El primer folio será `AR-AAAA-0001`.
5. **Salidas**: entregas a los centros de costo. El primer folio será `AE-AAAA-0001`.

Recuerde: la **fecha y hora** de cada acta la pone el sistema al guardar. Mantenga activada la **hora automática**
de Windows en el equipo donde corre el sistema.

---

## Problemas frecuentes

| Mensaje o síntoma | Causa | Solución |
|---|---|---|
| `'php' no se reconoce como un comando` | PHP no está en el PATH | Paso 1.1 (agregar `C:\xampp\php` al PATH) y abrir una consola nueva |
| `composer install` dice que falta `ext-gd`, `ext-zip` o `ext-intl` | Extensión desactivada | Paso 1.2 |
| `could not find driver` | Falta `pdo_mysql` | Paso 1.2 |
| `SQLSTATE[HY000] [2002]` o "No connection could be made" | MySQL no está iniciado | Iniciar MySQL en el XAMPP Control Panel |
| `SQLSTATE[HY000] [1049] Unknown database 'bodega_ti'` | No se creó la base | Paso 5 |
| `SQLSTATE[HY000] [1045] Access denied` | Usuario o contraseña de MySQL incorrectos | Revisar `DB_USERNAME` y `DB_PASSWORD` en `.env` |
| `No application encryption key has been specified` | Falta la clave | `php artisan key:generate` |
| `Vite manifest not found` o la página se ve sin estilos | No se compiló la interfaz | Paso 7 (`npm install` y `npm run build`) |
| El sistema queda en `:8001` en vez de `:8000` | El puerto 8000 ya está ocupado (por ejemplo, otra ventana con el sistema abierto) | Cerrar la otra ventana, o usar la dirección que muestra la consola |
| Error **419 Page Expired** al guardar | La sesión expiró | Recargar la página (F5) e intentar de nuevo |
| El PDF o el menú salen sin logo | Falta `gd` o no se copió el logo | Paso 1.2 y copiar el logo en `public/img/logos/logo.png` (o la ruta de `BODEGA_LOGO`) |
| Las fechas o folios salen con otra hora o año | Reloj del equipo incorrecto | Activar la hora automática de Windows (zona horaria Santiago) |
| Después de cambiar el `.env` no se ve el cambio | Configuración en caché | `php artisan optimize:clear` |
| Se olvidó la contraseña del administrador | — | Otro administrador la cambia en *Usuarios*, o crear uno nuevo con `php artisan bodega:crear-admin` |

---

## Después de instalar

- **Respaldos**, **traslado con datos** y **actualizaciones**: ver `README.md` (secciones 5, 6 y 7).
- Ante cualquier duda técnica del código: `CLAUDE.md` describe cómo está construido el sistema.

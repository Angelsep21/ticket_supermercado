# Prepara la carpeta publicar\ para subir el sistema a un hosting con PHP y MySQL (p. ej. InfinityFree):
#   publicar\supermercado_hosting.sql  -> se importa en phpMyAdmin del hosting (sin CREATE DATABASE ni USE,
#                                         porque el hosting ya te da la base de datos creada)
#   publicar\ticket_supermercado.zip   -> se sube a htdocs y se descomprime. Incluye model\config.php con
#                                         una llave del sello NUEVA y los datos de la BD por llenar.
# publicar\ no se sube a GitHub (.gitignore): ahí queda la llave.
# Ejecutar desde la carpeta del proyecto:
#   powershell -ExecutionPolicy Bypass -File instalar\preparar_hosting.ps1
$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$salida = Join-Path $raiz 'publicar'
$temp = Join-Path $salida 'archivos'
$utf8 = New-Object System.Text.UTF8Encoding($false)

if (-not (Get-Command tar.exe -ErrorAction SilentlyContinue)) { throw 'Se necesita tar.exe (incluido en Windows 10/11) para crear el ZIP.' }
if (Test-Path $salida) { Remove-Item -Recurse -Force $salida }
New-Item -ItemType Directory -Force $temp | Out-Null

# 1) SQL para el hosting
$sql = [IO.File]::ReadAllLines((Join-Path $raiz 'supermercado.sql'), $utf8) | Where-Object { $_ -notmatch '^\s*(CREATE DATABASE|USE )' }
[IO.File]::WriteAllLines((Join-Path $salida 'supermercado_hosting.sql'), [string[]]$sql, $utf8)

# 2) Archivos del sistema (sin pruebas, evidencias, instaladores, SQL ni la configuración local)
$excluir = @('tests', 'evidencias', 'instalar', 'publicar', '.git', '.claude', '.vscode', '.gitignore', 'README.md', 'supermercado.sql')
Get-ChildItem $raiz -Force | Where-Object { $excluir -notcontains $_.Name } |
    ForEach-Object { Copy-Item $_.FullName -Destination $temp -Recurse }
Remove-Item (Join-Path $temp 'model\config.php') -ErrorAction SilentlyContinue

# 3) model\config.php para el hosting, con una llave del sello nueva (64 caracteres hexadecimales)
$bytes = New-Object byte[] 32
[Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$llave = -join ($bytes | ForEach-Object { $_.ToString('x2') })
$config = @'
<?php
// Configuración del sistema en el hosting. Llena los 4 datos de la base de datos con lo que te da
// el panel del hosting (sección MySQL Databases). Este archivo NO se sube a GitHub.
return array(
    'db_host'     => 'ESCRIBE_EL_SERVIDOR_MYSQL',   // p. ej. sql123.infinityfree.com
    'db_nombre'   => 'ESCRIBE_EL_NOMBRE_DE_LA_BD',  // p. ej. if0_12345678_supermercado
    'db_usuario'  => 'ESCRIBE_EL_USUARIO_MYSQL',    // p. ej. if0_12345678
    'db_password' => 'ESCRIBE_LA_CONTRASENA_MYSQL', // en InfinityFree: la contraseña de tu cuenta de hosting
    'clave_sello' => '__LLAVE__',                   // generada al preparar el paquete: no la compartas
    'url_publica' => '',
    'mostrar_usuarios_prueba' => false,
);
'@
[IO.File]::WriteAllText((Join-Path $temp 'model\config.php'), $config.Replace('__LLAVE__', $llave), $utf8)

# 4) ZIP con rutas estilo Linux (el hosting lo descomprime en htdocs)
$zip = Join-Path $salida 'ticket_supermercado.zip'
$nombres = Get-ChildItem $temp -Force | ForEach-Object { $_.Name }
& tar.exe -a -c -f $zip -C $temp @nombres
if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear el ZIP.' }
Remove-Item -Recurse -Force $temp

Write-Host "Listo:"
Write-Host "  $salida\supermercado_hosting.sql"
Write-Host "  $zip  ($([math]::Round((Get-Item $zip).Length / 1KB)) KB)"
Write-Host "Llena los datos de la BD en model/config.php cuando lo subas al hosting."

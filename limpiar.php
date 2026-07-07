<?php
// Eliminamos la línea de CLI_SCRIPT para que funcione en el navegador
require('config.php');
require_once($CFG->libdir.'/adminlib.php');

// Solo permitimos que lo ejecute un administrador logueado por seguridad
require_login();
$context = context_system::instance();
require_capability('moodle/site:config', $context);

echo "<h2>Iniciando limpieza profunda...</h2>";

// 1. Limpiar OPcache (Caché de archivos PHP en el servidor)
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "✅ OPcache reseteado (los archivos .php se leerán de nuevo).<br>";
}

// 2. Limpiar caché de idiomas específicamente
$langcache = cache::make('core', 'string');
$langcache->purge();
echo "✅ Caché de cadenas de texto (idiomas) purgada.<br>";

// 3. Purga total de Moodle
purge_all_caches();
echo "✅ Todas las cachés de Moodle han sido purgadas.<br>";

echo "<br><b style='color:green'>¡Listo! Ahora intenta recargar la página de edición de la actividad.</b>";
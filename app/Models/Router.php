<?php

namespace App\Models;

use App\Support\RouterOsVersion;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Router extends Model
{
    use BelongsToTenant;

    protected $table = 'router';
    protected $fillable = [
        'name',
        'tenant_id',
        'ip',
        'ipv6',
        'failover',
        'external_id',
        'user_rb',
        'password_rb',
        'puerto_api',
        'puerto_www',
        'puerto_ssh',
        'lan_interface',
        'wan_interface',
        'vpn_username',
        'vpn_password',
        'comments',
        'rangos_ip',
        'cut_type_id',
        'billing_router_id',
        'firmware_version',
        'status',
        'coordinates',
        'agregar_cliente_mkt',
        'historial_trafico',
        'simple_queue',
        'control_pcq',
        'hotspot',
        'pppoe',
        'pppoe_limit_mode',
        'ip_bindings',
        'amarre',
        'dhcp_leases',
        'radius',
        'falla_general',
        'vpn_transport',
        'wg_private_key',
        'wg_public_key',
        'wg_address',
        'wg_listen_port',
    ];

    public $timestamps = true;

    protected $casts = [
        'coordinates' => 'json',
        'agregar_cliente_mkt' => 'boolean',
        'historial_trafico' => 'boolean',
        'simple_queue' => 'boolean',
        'control_pcq' => 'boolean',
        'hotspot' => 'boolean',
        'pppoe' => 'boolean',
        'ip_bindings' => 'boolean',
        'amarre' => 'boolean',
        'dhcp_leases' => 'boolean',
        'radius' => 'boolean',
        'falla_general' => 'boolean',

        // Credenciales cifradas en reposo. El cast descifra de forma transparente
        // al leer, así que todo el código sigue usando $router->password_rb.
        //
        // Historia, para que no se repita: la migración 2026_05_14_000001 copió
        // texto PLANO a unas columnas `*_encrypted` con un UPDATE de SQL crudo,
        // dando por hecho que el cast cifraría. El cast cifra al escribir POR
        // MODELO, no en SQL crudo, así que aquellas columnas quedaron en claro y
        // el cast lanzaba DecryptException en cada lectura. Se desactivó y las
        // credenciales siguieron en texto plano hasta la migración
        // 2026_07_31_000002, que cifra EN LA MISMA COLUMNA (con el modelo) y
        // elimina las `*_encrypted` duplicadas.
        //
        // Precaución: un valor cifrado NO es consultable en SQL. No añadas aquí
        // ninguna columna por la que se filtre (p. ej. pppoe_username, que tiene
        // índice único por router).
        'user_rb' => 'encrypted',
        'password_rb' => 'encrypted',
        'vpn_username' => 'encrypted',
        'vpn_password' => 'encrypted',

        // wg_public_key queda SIN cifrar a propósito: se compara contra los peers
        // que el CORE tiene registrados, y un valor cifrado no es consultable.
        'wg_private_key' => 'encrypted',
    ];

    /**
     * Secretos que nunca salen en una respuesta JSON (P-2 / KAN-45).
     *
     * Dan acceso SSH/API a equipos de red del ISP y a su túnel con el CORE, y
     * los serializaba el mismo proceso que atiende HTTP público. Se leen en el
     * servidor como siempre (`$router->password_rb`); lo que cambia es que ya no
     * viajan al navegador.
     *
     * El orden importó: RouterEdit.vue prellenaba la contraseña con lo que
     * devolvía la API y la reenviaba al guardar. Ahora el campo arranca vacío,
     * «en blanco = conservar», y sólo se envía si se escribe una nueva. Sin ese
     * cambio previo, ocultarla habría borrado la credencial en la primera
     * edición. Para saber si hay una guardada está `has_password_rb`.
     */
    protected $hidden = [
        'password_rb',
        'vpn_password',
        'wg_private_key',
    ];

    protected $appends = ['has_password_rb'];

    /** ¿Hay contraseña de gestión guardada? Lo que el formulario puede mostrar sin el secreto. */
    public function getHasPasswordRbAttribute(): bool
    {
        return filled($this->password_rb);
    }


    /** Transportes VPN admitidos entre el CORE y este router. */
    public const TRANSPORT_L2TP      = 'l2tp';
    public const TRANSPORT_WIREGUARD = 'wireguard';

    /**
     * Port the CORE must dial when it opens `/system ssh-exec` to this router.
     * RouterOS defaults to 22; deployments that move SSH elsewhere set
     * puerto_ssh.
     *
     * El script del túnel (VpnService::managementServicesBlock) deja el SSH
     * del router en ESTE puerto. Hasta la 1.10.0 lo fijaba a 22 y pisaba el
     * que el ISP hubiera puesto aquí.
     */
    public function sshPort(): int
    {
        $port = (int) ($this->puerto_ssh ?? 0);

        return $port > 0 ? $port : 22;
    }

    /**
     * Transporte EFECTIVO del túnel: el que ISPWatch usa de verdad para llegar
     * al router. Por defecto L2TP: es lo que corre la flota y lo único que
     * soporta RouterOS v6.
     *
     * La columna `vpn_transport` sola no basta. WireGuard está apagado en
     * ISPWatch (ver wireguardTransportEnabled), así que un router que la base
     * marque como WireGuard se gestiona igual por L2TP. Por eso aquí se mira el
     * interruptor y no solo la columna: todo lo que decide a qué dirección
     * marcar (RouterEndpointResolver, el script VPN, vpn:verify-tunnels) pasa
     * por este método.
     */
    public function vpnTransport(): string
    {
        return $this->vpn_transport === self::TRANSPORT_WIREGUARD && self::wireguardTransportEnabled()
            ? self::TRANSPORT_WIREGUARD
            : self::TRANSPORT_L2TP;
    }

    /**
     * ¿ISPWatch usa WireGuard como transporte hacia los routers?
     *
     * APAGADO por defecto desde el 2026-12-07. En la infraestructura del CORE,
     * el WireGuard es de OTRO aplicativo (Olterra); el de ISPWatch es L2TP. El
     * 30-jul CORE_TOCAIMA se pasó a WireGuard en la base de ISPWatch, y desde
     * entonces ISPWatch marcaba al overlay 172.18.16.2, que no era el suyo: las
     * altas no se cargaban al router y los clientes que pagaban seguían cortados,
     * mientras el túnel L2TP de ISPWatch estaba vivo y sin usar. Ver § 150 de
     * BITACORA_TECNICA.
     *
     * Se apaga y no se borra: el código WireGuard sigue probado y se reactiva
     * con MIKROTIK_WIREGUARD_TRANSPORT=true el día que ISPWatch tenga un CORE
     * donde el WireGuard sea suyo.
     */
    public static function wireguardTransportEnabled(): bool
    {
        return (bool) config('services.mikrotik.wireguard_transport', false);
    }

    /**
     * `vpn_transport_effective` en el JSON: por qué túnel lo gestiona ISPWatch
     * de verdad. La ficha lo muestra junto a la columna, porque las dos pueden
     * diferir (P-146): nadie pudo ver que Tocaima estaba marcado WireGuard.
     * No va en `$appends`: solo lo pide la ficha (RouterController::show).
     */
    public function getVpnTransportEffectiveAttribute(): string
    {
        return $this->vpnTransport();
    }

    /**
     * `vpn_configured` en la ficha: ¿ya se le generó a este router el script
     * del túnel? Generarlo deja la credencial del túnel guardada (L2TP:
     * vpn_username; WireGuard: la clave pública del peer), así que es eso lo
     * que se mira.
     *
     * Antes la ficha no lo sabía: «Editar router» abría con el interruptor
     * «Activar Script» apagado aunque el equipo llevara meses conectado, y el
     * operador creía que faltaba configurarlo.
     *
     * No dice si el túnel está ARRIBA: eso lo responde verify-vpn, en vivo.
     */
    public function getVpnConfiguredAttribute(): bool
    {
        return $this->usesWireguard()
            ? filled($this->wg_public_key)
            : filled($this->vpn_username);
    }

    public function usesWireguard(): bool
    {
        return $this->vpnTransport() === self::TRANSPORT_WIREGUARD;
    }

    /**
     * ¿El control de este router lo ejecuta un AAA externo?
     *
     * Cuando devuelve true, ISPWatch NO escribe la configuración por-cliente en
     * el RouterBoard: el equipo autentica contra un servidor RADIUS y el estado
     * del abonado no vive en el router. Es la compuerta que consulta
     * CustomerProvisioningService antes de abrir cualquier sesión SSH.
     */
    public function usesRadius(): bool
    {
        return (bool) $this->radius;
    }

    /**
     * ¿Se puede gestionar este equipo, o no hay por dónde entrarle?
     *
     * Devuelve `null` cuando sí, y si no, la razón EN CASTELLANO y lista para
     * enseñar: quien la lee es el cajero que acaba de recibir un pago, no un
     * programador leyendo un log.
     *
     * POR QUÉ ESTO EXISTE
     *
     * Un router dado de alta a medias —con nombre y poco más— no se distingue
     * de uno sano hasta que alguien intenta empujarle algo. Entonces el CORE
     * marca una dirección que no existe, o entrega credenciales vacías, y la
     * petición se queda esperando el tiempo de espera completo. Cuando eso
     * ocurre DENTRO de una petición HTTP —registrar un pago, por ejemplo— el
     * gateway la corta con un 504 y el cajero ve un error por algo que sí se
     * guardó. Ahí nacen los cobros dobles: vuelve a cobrar «porque falló».
     *
     * La comprobación es de base de datos, sin red: o están los datos, o no.
     *
     * TRES CAMINOS VÁLIDOS, no uno:
     *
     *  1. RADIUS. El estado del abonado no vive en el equipo, así que no hay
     *     nada que escribirle: gestionable por delegación.
     *  2. Overlay VPN (lo normal): identidad en el túnel + credenciales.
     *  3. Dirección alcanzable directa + credenciales, para el equipo que el
     *     CORE ve sin pasar por el túnel.
     */
    public function manageabilityIssue(): ?string
    {
        if ($this->usesRadius()) {
            return null;
        }

        $faltantes = [];

        // Sin dirección NI identidad de túnel no hay a dónde marcar. Se piden
        // «una de las dos» y no ambas: hay equipos que viven en el overlay y
        // cuya IP la reescribe el resolver, y otros con dirección fija.
        if (blank($this->ip) && blank($this->vpn_username)) {
            $faltantes[] = 'no tiene dirección IP ni usuario de VPN';
        }

        if (blank($this->user_rb) || blank($this->password_rb)) {
            $faltantes[] = 'le faltan el usuario y la contraseña del equipo';
        }

        if ($faltantes === []) {
            return null;
        }

        $nombre = $this->name ?: "#{$this->id}";

        return "El router «{$nombre}» " . implode(' y ', $faltantes)
            . ', así que ISPWatch no puede configurarlo. Complétalo en Routers → Editar, '
            . 'o márcalo como RADIUS si lo gestiona un AAA externo.';
    }

    /** Atajo legible del anterior. */
    public function isManageable(): bool
    {
        return $this->manageabilityIssue() === null;
    }

    /**
     * ¿El firmware admite WireGuard? Existe desde RouterOS 7.1; en v6 no hay.
     *
     * El campo llega en tres formatos —"7.23.1 (stable)" de /system resource,
     * "v7" del desplegable del formulario, "2" del id viejo de script_version—
     * y los tres tienen que entenderse igual. La lectura vive en
     * RouterOsVersion porque el pipeline de cortes hace exactamente la misma
     * interpretación y no pueden discrepar.
     */
    public static function firmwareSupportsWireguard(?string $version): bool
    {
        return RouterOsVersion::supportsWireguard($version);
    }

    public function cutType()
    {
        return $this->belongsTo(CutType::class, 'cut_type_id');
    }

    public function billingConfig()
    {
        return $this->belongsTo(Billing::class, 'billing_router_id');
    }

    /**
     * Alias of billingConfig() that serializes under the `billing` key, which
     * is the shape the router add/edit form expects (data.billing.*).
     */
    public function billing()
    {
        return $this->belongsTo(Billing::class, 'billing_router_id');
    }

    public function suspensionLogs()
    {
        return $this->hasMany(SuspensionActionLog::class);
    }

    public function customers()
    {
        return $this->hasMany(CustomerProfile::class, 'router_id');
    }
}

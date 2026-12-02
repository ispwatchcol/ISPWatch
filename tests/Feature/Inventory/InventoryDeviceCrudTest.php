<?php

namespace Tests\Feature\Inventory;

use App\Models\CustomerInstallation;
use App\Models\InstallationEquipment;
use App\Models\InventoryBranch;
use App\Models\InventoryDevice;
use App\Models\InventoryStock;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ver, editar y borrar un equipo desde la ficha de inventario.
 *
 * Estas pruebas existen por un fallo que llegó a producción: las rutas usaban
 * {inventory} mientras el controlador recibía InventoryDevice $inventoryDevice.
 * El route-model binding empareja por nombre, así que no ataba nada e inyectaba
 * un modelo VACÍO. Nada reventaba de forma visible —por eso pasó desapercibido—
 * pero ver un equipo devolvía un objeto en blanco, guardarlo respondía 422
 * diciendo que el serial ya estaba en uso (chocaba contra sí mismo) y borrarlo
 * contestaba "eliminado correctamente" dejando la fila intacta.
 *
 * Cada prueba de aquí falla si se vuelve a romper esa correspondencia.
 */
class InventoryDeviceCrudTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;
    private InventoryStock $stock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $role = Role::create(['name' => 'Admin', 'permissions' => ['*'], 'tenant_id' => $this->tenant->id]);
        $this->admin = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role_id'   => $role->id,
        ]);

        Sanctum::actingAs($this->admin);

        $this->stock = InventoryStock::create([
            'brand' => 'MIKROTIK', 'model' => 'LDF', 'price' => 150000, 'is_serialized' => true,
        ]);
    }

    private function device(array $attributes = []): InventoryDevice
    {
        return InventoryDevice::create(array_merge([
            'stock_id' => $this->stock->id,
            'serial'   => 'SN-001',
            'mac'      => 'AA:BB:CC:DD:EE:01',
        ], $attributes));
    }

    /** Un equipo de otra empresa, escrito saltándose el scope de tenant. */
    private function foreignDevice(Tenant $otherTenant, array $attributes = []): InventoryDevice
    {
        $device = new InventoryDevice(array_merge(['serial' => 'AJENO-1'], $attributes));
        $device->tenant_id = $otherTenant->id;
        $device->save();

        return $device;
    }

    #[Test]
    public function ver_un_equipo_devuelve_sus_datos(): void
    {
        $device = $this->device();

        $this->getJson("/api/inventory/{$device->id}")
            ->assertOk()
            ->assertJsonPath('id', $device->id)
            ->assertJsonPath('serial', 'SN-001')
            ->assertJsonPath('stock.model', 'LDF');
    }

    #[Test]
    public function editar_sin_tocar_el_serial_no_choca_contra_si_mismo(): void
    {
        $device = $this->device();

        $this->putJson("/api/inventory/{$device->id}", [
            'stock_id' => $this->stock->id,
            'serial'   => 'SN-001',
            'mac'      => 'AA:BB:CC:DD:EE:01',
        ])->assertOk();
    }

    #[Test]
    public function editar_guarda_los_cambios_en_el_equipo_correcto(): void
    {
        $device = $this->device();

        $this->putJson("/api/inventory/{$device->id}", [
            'stock_id' => $this->stock->id,
            'serial'   => 'SN-999',
            'mac'      => 'AA:BB:CC:DD:EE:99',
        ])
            ->assertOk()
            ->assertJsonPath('device.id', $device->id)
            ->assertJsonPath('device.serial', 'SN-999');

        $this->assertDatabaseHas('inventory_device', [
            'id' => $device->id, 'serial' => 'SN-999', 'mac' => 'AA:BB:CC:DD:EE:99',
        ]);
    }

    /**
     * El mensaje dice QUÉ equipo tiene ya el serial y dónde está (§ 145).
     *
     * La fecha va en hora de Bogotá: las 03:00 UTC del 12 son las 22:00 del 11,
     * y la operadora recuerda haberlo cargado el 11.
     */
    #[Test]
    public function el_serial_repetido_dentro_de_la_empresa_se_rechaza_en_español(): void
    {
        $this->travelTo('2026-11-12 03:00:00');
        $this->device(['serial' => 'SN-001', 'mac' => 'AA:BB:CC:DD:EE:01']);
        $this->travelBack();

        $this->postJson('/api/inventory', [
            'stock_id' => $this->stock->id,
            'serial'   => 'SN-001',
        ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.serial.0',
                'Ya tienes otro equipo registrado con este serial: MIKROTIK LDF · en bodega · ingresado el 11/11/2026.'
                . ' Ya está en el inventario: no hace falta cargarlo otra vez.'
            );
    }

    #[Test]
    public function el_duplicado_nombra_la_bodega_donde_esta(): void
    {
        $bodega = InventoryBranch::create(['name' => 'Bodega Norte']);
        $this->device(['serial' => 'SN-001'])->forceFill(['branch_id' => $bodega->id])->save();

        $mensaje = $this->postJson('/api/inventory', ['stock_id' => $this->stock->id, 'serial' => 'sn-001'])
            ->assertStatus(422)
            ->json('errors.serial.0');

        $this->assertStringContainsString('MIKROTIK LDF · en bodega (Bodega Norte)', $mensaje);
    }

    #[Test]
    public function el_duplicado_dice_a_quien_esta_asignado(): void
    {
        $tecnico = User::factory()->create([
            'tenant_id' => $this->tenant->id, 'user_name' => 'Juan', 'user_lastname' => 'Pérez',
        ]);
        $this->device(['serial' => 'SN-001'])
            ->forceFill(['status' => InventoryDevice::STATUS_ASSIGNED, 'user_id' => $tecnico->id])->save();

        $mensaje = $this->postJson('/api/inventory', ['stock_id' => $this->stock->id, 'serial' => 'SN-001'])
            ->assertStatus(422)
            ->json('errors.serial.0');

        $this->assertStringContainsString('asignado a Juan Pérez', $mensaje);
    }

    #[Test]
    public function el_duplicado_dice_en_casa_de_que_cliente_esta_instalado(): void
    {
        $cliente = User::factory()->create([
            'tenant_id' => $this->tenant->id, 'user_name' => 'María', 'user_lastname' => 'Gómez',
        ]);
        $this->device(['serial' => 'SN-001'])
            ->forceFill(['status' => InventoryDevice::STATUS_INSTALLED, 'customer_id' => $cliente->id])->save();

        $mensaje = $this->postJson('/api/inventory', ['stock_id' => $this->stock->id, 'serial' => 'SN-001'])
            ->assertStatus(422)
            ->json('errors.serial.0');

        $this->assertStringContainsString('instalado · Cliente: María Gómez', $mensaje);
    }

    /** De baja el serial sigue ocupado, y el mensaje explica por qué en vez de «ya está en el inventario». */
    #[Test]
    public function el_duplicado_de_baja_explica_por_que_el_serial_sigue_ocupado(): void
    {
        $this->device(['serial' => 'SN-001'])->forceFill(['status' => InventoryDevice::STATUS_RETIRED])->save();

        $mensaje = $this->postJson('/api/inventory', ['stock_id' => $this->stock->id, 'serial' => 'SN-001'])
            ->assertStatus(422)
            ->json('errors.serial.0');

        $this->assertStringContainsString('dado de baja', $mensaje);
        $this->assertStringContainsString('conserva su serial', $mensaje);
        $this->assertStringNotContainsString('no hace falta cargarlo', $mensaje);
    }

    /** Borrar el modelo deja el equipo con stock_id NULL y el serial ocupado (P-138). */
    #[Test]
    public function el_duplicado_cuyo_modelo_se_borro_sale_sin_modelo(): void
    {
        $this->device(['serial' => 'SN-001'])->forceFill(['stock_id' => null])->save();

        $mensaje = $this->postJson('/api/inventory', ['stock_id' => $this->stock->id, 'serial' => 'SN-001'])
            ->assertStatus(422)
            ->json('errors.serial.0');

        $this->assertStringStartsWith('Ya tienes otro equipo registrado con este serial: sin modelo · en bodega', $mensaje);
    }

    #[Test]
    public function la_mac_repetida_tambien_dice_donde_esta_el_equipo(): void
    {
        $this->device(['serial' => 'SN-001', 'mac' => 'AA:BB:CC:DD:EE:01']);

        $mensaje = $this->postJson('/api/inventory', [
            'stock_id' => $this->stock->id, 'serial' => 'SN-002', 'mac' => 'aa:bb:cc:dd:ee:01',
        ])
            ->assertStatus(422)
            ->json('errors.mac.0');

        $this->assertStringStartsWith('Ya tienes otro equipo registrado con esta MAC: MIKROTIK LDF · en bodega', $mensaje);
    }

    #[Test]
    public function el_serial_de_otra_empresa_no_bloquea_el_alta(): void
    {
        $other = Tenant::factory()->create();
        $this->foreignDevice($other, ['serial' => 'SN-COMPARTIDO']);

        $this->postJson('/api/inventory', [
            'stock_id' => $this->stock->id,
            'serial'   => 'SN-COMPARTIDO',
        ])->assertCreated();
    }

    #[Test]
    public function borrar_un_equipo_lo_borra_de_verdad(): void
    {
        $device = $this->device();

        $this->deleteJson("/api/inventory/{$device->id}")->assertOk();

        $this->assertDatabaseMissing('inventory_device', ['id' => $device->id]);
    }

    #[Test]
    public function un_equipo_instalado_en_casa_de_un_cliente_no_se_puede_borrar(): void
    {
        $device = $this->device(['status' => InventoryDevice::STATUS_INSTALLED]);

        $this->deleteJson("/api/inventory/{$device->id}")->assertStatus(422);

        $this->assertDatabaseHas('inventory_device', ['id' => $device->id]);
    }

    /**
     * REGLA CAMBIADA (PR F3, § 78). Antes esto esperaba un 422.
     *
     * «Figura en una hoja de instalación» era un proxy válido de «está puesto en
     * casa de alguien» mientras la ÚNICA forma de devolver un equipo fuera
     * BORRAR esa línea. Desde que el retiro por ticket existe, la línea vieja se
     * CONSERVA a propósito —es el registro de una visita que sí ocurrió— y el
     * proxy pasó a mentir: un aparato ya devuelto a bodega seguía teniéndola, y
     * el guard lo rechazaba para siempre con un mensaje falso y sin salida
     * posible, porque el operador YA lo había devuelto.
     *
     * Ahora «dónde está hoy» lo responde sólo `inventory_device.status`, que es
     * quien lo sabe. Lo que sí sigue frenando el borrado es que el equipo esté
     * referenciado por un ticket —ver `TicketEquipmentTest`—, porque esa hoja
     * perdería el serial.
     */
    #[Test]
    public function un_equipo_devuelto_a_bodega_se_borra_aunque_tenga_historial_de_instalacion(): void
    {
        $device   = $this->device(['status' => InventoryDevice::STATUS_STOCK]);
        $customer = User::factory()->create(['tenant_id' => $this->tenant->id]);

        $installation = CustomerInstallation::create([
            'tenant_id'      => $this->tenant->id,
            'customer_id'    => $customer->id,
            'technician_id'  => $this->admin->id,
            'scheduled_date' => now()->toDateString(),
            'status'         => 'pendiente',
        ]);

        InstallationEquipment::create([
            'installation_id' => $installation->id,
            'stock_id'        => $this->stock->id,
            'device_id'       => $device->id,
            'quantity'        => 1,
        ]);

        $this->deleteJson("/api/inventory/{$device->id}")->assertOk();

        $this->assertDatabaseMissing('inventory_device', ['id' => $device->id]);

        // La línea de la instalación sobrevive al borrado del equipo: pierde el
        // vínculo por `SET NULL`, que es la deuda anotada como P-58, pero la
        // visita sigue constando con su marca y modelo.
        $this->assertDatabaseHas('installation_equipment', ['installation_id' => $installation->id]);
    }

    #[Test]
    public function un_equipo_de_otra_empresa_no_se_ve_ni_se_edita_ni_se_borra(): void
    {
        $other   = Tenant::factory()->create();
        $foreign = $this->foreignDevice($other);

        $this->getJson("/api/inventory/{$foreign->id}")->assertNotFound();
        $this->putJson("/api/inventory/{$foreign->id}", ['serial' => 'HACKEADO'])->assertNotFound();
        $this->deleteJson("/api/inventory/{$foreign->id}")->assertNotFound();

        $this->assertDatabaseHas('inventory_device', ['id' => $foreign->id, 'serial' => 'AJENO-1']);
    }
}

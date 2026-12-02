"""Pruebas del flujo comercial con datos de ejemplo. Ejecutar:  python -m unittest -v"""
import unittest
from datetime import date, timedelta

import crm
import seed

HOY = date(2026, 12, 2)


def d(n):
    return (HOY + timedelta(days=n)).isoformat()


class FlujoComercial(unittest.TestCase):
    def setUp(self):
        self.conn = crm.conectar(":memory:")
        self.addCleanup(self.conn.close)

    # ---- 1. Registro
    def test_registrar_prospecto_nuevo(self):
        pid = crm.crear_prospecto(self.conn, "Carla", "Tienda virtual", telefono="987654321", hoy=HOY)
        p = crm.consultar(self.conn, pid, hoy=HOY)
        self.assertEqual(p["estado"], "Nuevo")
        self.assertEqual(p["proximo_seguimiento"], d(1))          # primer contacto: mañana
        self.assertEqual(p["historial"][0]["estado_nuevo"], "Nuevo")

    def test_validaciones_registro(self):
        with self.assertRaises(ValueError):
            crm.crear_prospecto(self.conn, "", "Diseño web", telefono="1", hoy=HOY)
        with self.assertRaises(ValueError):
            crm.crear_prospecto(self.conn, "X", "Servicio inexistente", telefono="1", hoy=HOY)
        with self.assertRaises(ValueError):
            crm.crear_prospecto(self.conn, "X", "Diseño web", hoy=HOY)           # sin teléfono ni correo
        with self.assertRaises(ValueError):
            crm.crear_prospecto(self.conn, "X", "Diseño web", email="no-es-correo", hoy=HOY)

    def test_detecta_duplicados(self):
        crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="987 654 321", email="a@x.pe", hoy=HOY)
        with self.assertRaisesRegex(ValueError, "correo"):
            crm.crear_prospecto(self.conn, "B", "Diseño web", email="A@X.pe", hoy=HOY)
        with self.assertRaisesRegex(ValueError, "teléfono"):
            crm.crear_prospecto(self.conn, "B", "Diseño web", telefono="+51 987654321", hoy=HOY)

    # ---- 2. Clasificación
    def test_clasificacion_por_servicio(self):
        seed.cargar(self.conn, HOY)
        web = crm.listar(self.conn, servicio="Diseño web")
        self.assertEqual({p["empresa"] for p in web}, {"Uniformes Andinos SAC", "Grupo IEC"})
        res = crm.resumen_embudo(self.conn)
        self.assertEqual(sum(res["por_servicio"].values()), 8)
        self.assertEqual(res["por_servicio"]["Tienda virtual"], 1)

    # ---- 3. Contactos
    def test_contacto_avanza_estado_y_programa_seguimiento(self):
        pid = crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="911", hoy=HOY)
        seg = crm.registrar_contacto(self.conn, pid, "Llamada", "Primer contacto", hoy=HOY)
        p = crm.consultar(self.conn, pid, hoy=HOY)
        self.assertEqual(p["estado"], "Contactado")                # Nuevo -> Contactado automático
        self.assertEqual(seg, HOY + timedelta(days=3))             # fecha por defecto
        self.assertEqual(p["total_contactos"], 1)
        self.assertEqual(p["historial"][0]["estado_nuevo"], "Contactado")

    def test_contacto_con_fecha_elegida(self):
        pid = crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="911", hoy=HOY)
        crm.registrar_contacto(self.conn, pid, "WhatsApp", "Envié info", proximo_seguimiento=d(10), hoy=HOY)
        self.assertEqual(crm.consultar(self.conn, pid, hoy=HOY)["proximo_seguimiento"], d(10))

    def test_reglas_de_fechas_en_contacto(self):
        pid = crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="911", hoy=HOY)
        with self.assertRaises(ValueError):                         # seguimiento <= contacto
            crm.registrar_contacto(self.conn, pid, "Llamada", "x", proximo_seguimiento=d(0), hoy=HOY)
        with self.assertRaises(ValueError):                         # contacto futuro
            crm.registrar_contacto(self.conn, pid, "Llamada", "x", fecha=d(2), hoy=HOY)
        with self.assertRaises(ValueError):                         # sin resumen
            crm.registrar_contacto(self.conn, pid, "Llamada", " ", hoy=HOY)

    # ---- 4. Cierre
    def test_ganado_limpia_seguimiento_y_bloquea_contactos(self):
        pid = crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="911", hoy=HOY)
        crm.registrar_contacto(self.conn, pid, "Reunión", "Cierre", nuevo_estado="Ganado", hoy=HOY)
        p = crm.consultar(self.conn, pid, hoy=HOY)
        self.assertIsNone(p["proximo_seguimiento"])
        self.assertEqual(p["situacion"], "Ganado")
        with self.assertRaises(ValueError):
            crm.registrar_contacto(self.conn, pid, "Llamada", "otra vez", hoy=HOY)

    def test_perdido_exige_motivo(self):
        pid = crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="911", hoy=HOY)
        with self.assertRaises(ValueError):
            crm.cambiar_estado(self.conn, pid, "Perdido", hoy=HOY)
        crm.cambiar_estado(self.conn, pid, "Perdido", motivo="Sin presupuesto", hoy=HOY)
        p = crm.consultar(self.conn, pid, hoy=HOY)
        self.assertEqual(p["motivo_perdida"], "Sin presupuesto")
        self.assertIsNone(p["proximo_seguimiento"])

    def test_reabrir_oportunidad_reprograma(self):
        pid = crm.crear_prospecto(self.conn, "A", "Diseño web", telefono="911", hoy=HOY)
        crm.cambiar_estado(self.conn, pid, "Perdido", motivo="x", hoy=HOY)
        crm.cambiar_estado(self.conn, pid, "Contactado", hoy=HOY)
        self.assertEqual(crm.consultar(self.conn, pid, hoy=HOY)["proximo_seguimiento"], d(3))

    # ---- 5. Recordatorios
    def test_recordatorios_con_datos_de_ejemplo(self):
        ids = seed.cargar(self.conn, HOY)
        r = crm.recordatorios(self.conn, hoy=HOY, dias_adelante=3)
        nombres = lambda lst: {p["empresa"] for p in lst}                      # noqa: E731
        self.assertEqual(nombres(r["vencidos"]), {"Uniformes Andinos SAC", "Rojas & Asociados Contadores"})
        self.assertEqual(nombres(r["hoy"]), {"Librería Book Lovers", "Delgado Ingeniería"})
        self.assertEqual(nombres(r["proximos"]), {"Chevere Imports", "Beltec Energía"})
        self.assertEqual(r["sin_seguimiento"], [])
        # los cerrados nunca generan recordatorios
        todos = r["vencidos"] + r["hoy"] + r["proximos"]
        self.assertNotIn(ids["ganado"], {p["id"] for p in todos})
        self.assertNotIn(ids["perdido"], {p["id"] for p in todos})
        # orden: el más atrasado primero
        self.assertEqual(r["vencidos"][0]["empresa"], "Uniformes Andinos SAC")

    def test_recordatorio_desaparece_al_registrar_contacto(self):
        ids = seed.cargar(self.conn, HOY)
        pid = ids["uniformes"]                                                 # estaba vencido
        crm.registrar_contacto(self.conn, pid, "Llamada", "Se habló con Jorge", hoy=HOY)
        r = crm.recordatorios(self.conn, hoy=HOY)
        self.assertNotIn(pid, {p["id"] for p in r["vencidos"]})
        self.assertEqual(crm.consultar(self.conn, pid, hoy=HOY)["proximo_seguimiento"], d(3))

    def test_recordatorios_cambian_con_el_paso_del_tiempo(self):
        seed.cargar(self.conn, HOY)
        r = crm.recordatorios(self.conn, hoy=HOY + timedelta(days=5))
        self.assertGreaterEqual(len(r["vencidos"]), 5)       # nadie fue contactado en 5 días

    def test_estancados(self):
        seed.cargar(self.conn, HOY)
        r = crm.recordatorios(self.conn, hoy=HOY)
        self.assertIn("Rojas & Asociados Contadores", {p["empresa"] for p in r["estancados"]}
                      | {p["empresa"] for p in r["vencidos"]})

    # ---- 6. Consulta de estado
    def test_consultar_estado_oportunidad(self):
        ids = seed.cargar(self.conn, HOY)
        p = crm.consultar(self.conn, ids["libreria"], hoy=HOY)
        self.assertEqual(p["estado"], "Cotización enviada")
        self.assertEqual(p["total_contactos"], 3)
        self.assertEqual(p["ultimo_contacto"], d(-3))
        self.assertEqual(p["dias_sin_contacto"], 3)
        self.assertEqual(p["situacion"], "Seguimiento HOY")
        self.assertEqual([h["estado_nuevo"] for h in p["historial"]],
                         ["Cotización enviada", "Contactado", "Nuevo"])
        v = crm.consultar(self.conn, ids["uniformes"], hoy=HOY)
        self.assertIn("VENCIDO", v["situacion"])
        self.assertEqual(crm.consultar(self.conn, ids["perdido"], hoy=HOY)["motivo_perdida"],
                         "Presupuesto muy bajo")

    def test_embudo_y_tasa_cierre(self):
        seed.cargar(self.conn, HOY)
        res = crm.resumen_embudo(self.conn)
        self.assertEqual(res["por_estado"]["Ganado"]["cantidad"], 1)
        self.assertEqual(res["por_estado"]["Perdido"]["cantidad"], 1)
        self.assertEqual(res["tasa_cierre"], 50.0)
        self.assertEqual(res["por_estado"]["Negociación"]["valor"], 15000)

    def test_busqueda_por_texto(self):
        seed.cargar(self.conn, HOY)
        self.assertEqual(len(crm.listar(self.conn, texto="beltec")), 1)
        self.assertEqual(len(crm.listar(self.conn, solo_abiertos=True)), 6)


if __name__ == "__main__":
    unittest.main(verbosity=2)

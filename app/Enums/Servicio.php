<?php

namespace App\Enums;

enum Servicio: string
{
    use ConEtiquetas;

    case DisenoWeb = 'diseno_web';
    case TiendaVirtual = 'tienda_virtual';
    case CatalogoWhatsapp = 'catalogo_whatsapp';
    case AplicacionWeb = 'aplicacion_web';
    case MarketingDigital = 'marketing_digital';
    case PosicionamientoSeo = 'seo';
    case CorreosCorporativos = 'correos_corporativos';
    case SoporteTi = 'soporte_ti';
    case ConsultoriaInformatica = 'consultoria_informatica';
    case ConfiguracionFirewall = 'configuracion_firewall';
    case CableadoRed = 'cableado_red';
    case AuditoriaCiberseguridad = 'auditoria_ciberseguridad';
    case ImplementacionVpn = 'implementacion_vpn';

    public function label(): string
    {
        return match ($this) {
            self::DisenoWeb => 'Diseño web',
            self::TiendaVirtual => 'Tienda virtual',
            self::CatalogoWhatsapp => 'Catálogo con WhatsApp',
            self::AplicacionWeb => 'Aplicación web a medida',
            self::MarketingDigital => 'Marketing digital',
            self::PosicionamientoSeo => 'Posicionamiento SEO',
            self::CorreosCorporativos => 'Correos corporativos',
            self::SoporteTi => 'Soporte TI (presencial y remoto)',
            self::ConsultoriaInformatica => 'Consultoría informática',
            self::ConfiguracionFirewall => 'Configuración de firewall',
            self::CableadoRed => 'Cableado de red',
            self::AuditoriaCiberseguridad => 'Auditoría de ciberseguridad',
            self::ImplementacionVpn => 'Implementación de VPN',
        };
    }
}

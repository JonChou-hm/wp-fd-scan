<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Data {
    public static function regions() {
        return array(
            'CL-AP' => array(
                'name' => 'Región de Arica y Parinacota',
                'communes' => array('Arica', 'Camarones', 'General Lagos', 'Putre'),
            ),
            'CL-TA' => array(
                'name' => 'Región de Tarapacá',
                'communes' => array('Alto Hospicio', 'Camiña', 'Colchane', 'Huara', 'Iquique', 'Pica', 'Pozo Almonte'),
            ),
            'CL-AN' => array(
                'name' => 'Región de Antofagasta',
                'communes' => array('Antofagasta', 'Calama', 'María Elena', 'Mejillones', 'Ollagüe', 'San Pedro de Atacama', 'Sierra Gorda', 'Taltal', 'Tocopilla'),
            ),
            'CL-AT' => array(
                'name' => 'Región de Atacama',
                'communes' => array('Alto del Carmen', 'Caldera', 'Chañaral', 'Copiapó', 'Diego de Almagro', 'Freirina', 'Huasco', 'Tierra Amarilla', 'Vallenar'),
            ),
            'CL-CO' => array(
                'name' => 'Región de Coquimbo',
                'communes' => array('Andacollo', 'Canela', 'Combarbalá', 'Coquimbo', 'Illapel', 'La Higuera', 'La Serena', 'Los Vilos', 'Monte Patria', 'Ovalle', 'Paiguano', 'Punitaqui', 'Río Hurtado', 'Salamanca', 'Vicuña'),
            ),
            'CL-VS' => array(
                'name' => 'Región de Valparaíso',
                'communes' => array('Algarrobo', 'Cabildo', 'Calera', 'Calle Larga', 'Cartagena', 'Casablanca', 'Catemu', 'Concón', 'El Quisco', 'El Tabo', 'Hijuelas', 'Isla de Pascua', 'Juan Fernández', 'La Cruz', 'La Ligua', 'Limache', 'Llaillay', 'Los Andes', 'Nogales', 'Olmué', 'Panquehue', 'Papudo', 'Petorca', 'Puchuncaví', 'Putaendo', 'Quillota', 'Quilpué', 'Quintero', 'Rinconada', 'San Antonio', 'San Esteban', 'San Felipe', 'Santa María', 'Santo Domingo', 'Valparaíso', 'Villa Alemana', 'Viña del Mar', 'Zapallar'),
            ),
            'CL-LI' => array(
                'name' => 'Región del Libertador General Bernardo O’Higgins',
                'communes' => array('Chépica', 'Chimbarongo', 'Codegua', 'Coinco', 'Coltauco', 'Doñihue', 'Graneros', 'La Estrella', 'Las Cabras', 'Litueche', 'Lolol', 'Machalí', 'Malloa', 'Marchigüe', 'Mostazal', 'Nancagua', 'Navidad', 'Olivar', 'Palmilla', 'Paredones', 'Peralillo', 'Peumo', 'Pichidegua', 'Pichilemu', 'Placilla', 'Pumanque', 'Quinta de Tilcoco', 'Rancagua', 'Rengo', 'Requínoa', 'San Fernando', 'San Vicente', 'Santa Cruz'),
            ),
            'CL-ML' => array(
                'name' => 'Región del Maule',
                'communes' => array('Cauquenes', 'Chanco', 'Colbún', 'Constitución', 'Curepto', 'Curicó', 'Empedrado', 'Hualañé', 'Licantén', 'Linares', 'Longaví', 'Maule', 'Molina', 'Parral', 'Pelarco', 'Pelluhue', 'Pencahue', 'Rauco', 'Retiro', 'Río Claro', 'Romeral', 'Sagrada Familia', 'San Clemente', 'San Javier', 'San Rafael', 'Talca', 'Teno', 'Vichuquén', 'Villa Alegre', 'Yerbas Buenas'),
            ),
            'CL-NB' => array(
                'name' => 'Región de Ñuble',
                'communes' => array('Bulnes', 'Chillán', 'Chillán Viejo', 'Cobquecura', 'Coelemu', 'Coihueco', 'El Carmen', 'Ninhue', 'Ñiquén', 'Pemuco', 'Pinto', 'Portezuelo', 'Quillón', 'Quirihue', 'Ránquil', 'San Carlos', 'San Fabián', 'San Ignacio', 'San Nicolás', 'Treguaco', 'Yungay'),
            ),
            'CL-BI' => array(
                'name' => 'Región del Biobío',
                'communes' => array('Alto Biobío', 'Antuco', 'Arauco', 'Cabrero', 'Cañete', 'Chiguayante', 'Concepción', 'Contulmo', 'Coronel', 'Curanilahue', 'Florida', 'Hualpén', 'Hualqui', 'Laja', 'Lebu', 'Los Álamos', 'Los Ángeles', 'Lota', 'Mulchén', 'Nacimiento', 'Negrete', 'Penco', 'Quilaco', 'Quilleco', 'San Pedro de la Paz', 'San Rosendo', 'Santa Bárbara', 'Santa Juana', 'Talcahuano', 'Tirúa', 'Tomé', 'Tucapel', 'Yumbel'),
            ),
            'CL-AR' => array(
                'name' => 'Región de La Araucanía',
                'communes' => array('Angol', 'Carahue', 'Cholchol', 'Collipulli', 'Cunco', 'Curacautín', 'Curarrehue', 'Ercilla', 'Freire', 'Galvarino', 'Gorbea', 'Lautaro', 'Loncoche', 'Lonquimay', 'Los Sauces', 'Lumaco', 'Melipeuco', 'Nueva Imperial', 'Padre las Casas', 'Perquenco', 'Pitrufquén', 'Pucón', 'Purén', 'Renaico', 'Saavedra', 'Temuco', 'Teodoro Schmidt', 'Toltén', 'Traiguén', 'Victoria', 'Vilcún', 'Villarrica'),
            ),
            'CL-LR' => array(
                'name' => 'Región de Los Ríos',
                'communes' => array('Corral', 'Futrono', 'La Unión', 'Lago Ranco', 'Lanco', 'Los Lagos', 'Máfil', 'Mariquina', 'Paillaco', 'Panguipulli', 'Río Bueno', 'Valdivia'),
            ),
            'CL-LL' => array(
                'name' => 'Región de Los Lagos',
                'communes' => array('Ancud', 'Calbuco', 'Castro', 'Chaitén', 'Chonchi', 'Cochamó', 'Curaco de Vélez', 'Dalcahue', 'Fresia', 'Frutillar', 'Futaleufú', 'Hualaihué', 'Llanquihue', 'Los Muermos', 'Maullín', 'Osorno', 'Palena', 'Puerto Montt', 'Puerto Octay', 'Puerto Varas', 'Puqueldón', 'Purranque', 'Puyehue', 'Queilén', 'Quellón', 'Quemchi', 'Quinchao', 'Río Negro', 'San Juan de la Costa', 'San Pablo'),
            ),
            'CL-AI' => array(
                'name' => 'Región de Aysén del General Carlos Ibáñez del Campo',
                'communes' => array('Aysén', 'Chile Chico', 'Cisnes', 'Cochrane', 'Coyhaique', 'Guaitecas', 'Lago Verde', 'O’Higgins', 'Río Ibáñez', 'Tortel'),
            ),
            'CL-MA' => array(
                'name' => 'Región de Magallanes y de la Antártica Chilena',
                'communes' => array('Antártica', 'Cabo de Hornos', 'Laguna Blanca', 'Natales', 'Porvenir', 'Primavera', 'Punta Arenas', 'Río Verde', 'San Gregorio', 'Timaukel', 'Torres del Paine'),
            ),
            'CL-RM' => array(
                'name' => 'Región Metropolitana de Santiago',
                'communes' => array('Alhué', 'Buin', 'Calera de Tango', 'Cerrillos', 'Cerro Navia', 'Colina', 'Conchalí', 'Curacaví', 'El Bosque', 'El Monte', 'Estación Central', 'Huechuraba', 'Independencia', 'Isla de Maipo', 'La Cisterna', 'La Florida', 'La Granja', 'Lampa', 'La Pintana', 'La Reina', 'Las Condes', 'Lo Barnechea', 'Lo Espejo', 'Lo Prado', 'Macul', 'Maipú', 'María Pinto', 'Melipilla', 'Ñuñoa', 'Padre Hurtado', 'Paine', 'Pedro Aguirre Cerda', 'Peñaflor', 'Peñalolén', 'Pirque', 'Providencia', 'Pudahuel', 'Puente Alto', 'Quilicura', 'Quinta Normal', 'Recoleta', 'Renca', 'San Bernardo', 'San Joaquín', 'San José de Maipo', 'San Miguel', 'San Pedro', 'San Ramón', 'Santiago', 'Talagante', 'Tiltil', 'Vitacura'),
            ),
        );
    }

    public static function flat_communes() {
        $all = array();

        foreach ( self::regions() as $region_code => $region_data ) {
            foreach ( $region_data['communes'] as $commune ) {
                $all[] = array(
                    'region_code' => $region_code,
                    'region_name' => $region_data['name'],
                    'commune'     => $commune,
                );
            }
        }

        return $all;
    }

    public static function commune_choices() {
        $choices = array( '' => __( 'Selecciona una comuna', 'chile-shipping-for-woocommerce' ) );

        foreach ( self::regions() as $region_data ) {
            foreach ( $region_data['communes'] as $commune ) {
                $choices[ $commune ] = $commune;
            }
        }

        return $choices;
    }

    public static function commune_choices_by_region() {
        $choices = array();

        foreach ( self::regions() as $region_code => $region_data ) {
            $choices[ $region_code ] = array();

            foreach ( $region_data['communes'] as $commune ) {
                $choices[ $region_code ][ $commune ] = $commune;
            }
        }

        return $choices;
    }

    public static function commune_belongs_to_region( $commune, $region_code ) {
        $region_code = sanitize_text_field( (string) $region_code );
        $commune_key = self::normalize_commune_name( $commune );
        $regions     = self::regions();

        if ( '' === $region_code || ! isset( $regions[ $region_code ] ) ) {
            return false;
        }

        foreach ( $regions[ $region_code ]['communes'] as $region_commune ) {
            if ( self::normalize_commune_name( $region_commune ) === $commune_key ) {
                return true;
            }
        }

        return false;
    }

    public static function block_commune_choices() {
        $choices = array();

        foreach ( self::regions() as $region_data ) {
            foreach ( $region_data['communes'] as $commune ) {
                $choices[] = array(
                    'value' => $commune,
                    'label' => $commune,
                );
            }
        }

        return $choices;
    }

    public static function region_options() {
        $options = array( '' => __( 'Todas las regiones', 'chile-shipping-for-woocommerce' ) );

        foreach ( self::regions() as $region_code => $region_data ) {
            $options[ $region_code ] = $region_data['name'];
        }

        return $options;
    }

    public static function default_rates() {
        $preset_costs = array(
            'Renca'        => 3990,
            'Santiago'     => 3490,
            'Providencia'  => 3490,
            'Las Condes'   => 3990,
            'Maipú'        => 3990,
            'Puente Alto'  => 4490,
            'San Bernardo' => 4490,
            'Valparaíso'   => 6990,
            'Viña del Mar' => 6990,
            'Concepción'   => 7990,
        );

        $rows = array();

        foreach ( self::flat_communes() as $row ) {
            $rows[] = array(
                'region_code' => $row['region_code'],
                'region_name' => $row['region_name'],
                'commune'     => $row['commune'],
                'cost'        => isset( $preset_costs[ $row['commune'] ] ) ? $preset_costs[ $row['commune'] ] : '',
            );
        }

        return $rows;
    }

    public static function settings_value( $key, $default = '' ) {
        $settings = get_option( 'chileshippingfw_settings', array() );
        return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
    }

    public static function merge_rates_with_catalog( $saved_rows = array() ) {
        $catalog = self::flat_communes();
        $indexed = array();

        if ( is_array( $saved_rows ) ) {
            foreach ( $saved_rows as $row ) {
                if ( empty( $row['commune'] ) ) {
                    continue;
                }

                $indexed[ self::normalize_commune_name( $row['commune'] ) ] = array(
                    'cost' => isset( $row['cost'] ) && '' !== $row['cost'] ? wc_format_decimal( $row['cost'] ) : '',
                );
            }
        }

        $merged = array();

        foreach ( $catalog as $row ) {
            $key = self::normalize_commune_name( $row['commune'] );

            $merged[] = array(
                'region_code' => $row['region_code'],
                'region_name' => $row['region_name'],
                'commune'     => $row['commune'],
                'cost'        => isset( $indexed[ $key ] ) ? $indexed[ $key ]['cost'] : '',
            );
        }

        return $merged;
    }

    public static function commune_catalog_index() {
        $indexed = array();

        foreach ( self::flat_communes() as $row ) {
            $indexed[ self::normalize_commune_name( $row['commune'] ) ] = $row;
        }

        return $indexed;
    }

    public static function commune_catalog_row( $commune ) {
        $indexed = self::commune_catalog_index();
        $key     = self::normalize_commune_name( $commune );

        return isset( $indexed[ $key ] ) ? $indexed[ $key ] : null;
    }

    public static function commune_cost_map() {
        $rows = self::merge_rates_with_catalog( get_option( 'chileshippingfw_commune_rates', array() ) );
        $map  = array();

        foreach ( $rows as $row ) {
            if ( '' === $row['cost'] ) {
                continue;
            }

            $map[ self::normalize_commune_name( $row['commune'] ) ] = (float) $row['cost'];
        }

        return $map;
    }



    public static function built_in_carriers() {
        return array(
            'chilexpress' => 'Chilexpress',
            'starken'     => 'Starken',
            'bluexpress'  => 'Bluexpress',
        );
    }

    public static function custom_carriers( $include_disabled = false ) {
        $saved = get_option( 'chileshippingfw_custom_carriers', array() );
        $rows  = array();

        if ( ! is_array( $saved ) ) {
            return $rows;
        }

        foreach ( $saved as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $slug = isset( $row['slug'] ) ? sanitize_title( $row['slug'] ) : '';
            if ( '' === $slug ) {
                continue;
            }

            $enabled = empty( $row['enabled'] ) ? 'no' : ( 'yes' === $row['enabled'] ? 'yes' : 'no' );
            if ( ! $include_disabled && 'yes' !== $enabled ) {
                continue;
            }

            $rows[ $slug ] = array(
                'enabled' => $enabled,
                'label'   => isset( $row['label'] ) && '' !== $row['label'] ? sanitize_text_field( $row['label'] ) : ucfirst( str_replace( '-', ' ', $slug ) ),
                'slug'    => $slug,
                'note'    => isset( $row['note'] ) ? sanitize_text_field( $row['note'] ) : '',
            );
        }

        return $rows;
    }

    public static function carrier_options( $include_disabled_custom = false ) {
        $options = self::built_in_carriers();

        foreach ( self::custom_carriers( $include_disabled_custom ) as $slug => $row ) {
            if ( isset( $options[ $slug ] ) ) {
                continue;
            }
            $options[ $slug ] = $row['label'];
        }

        return $options;
    }

    public static function merge_courier_rates_with_catalog( $saved_rows = array(), $carrier_options = array() ) {
        $catalog = self::flat_communes();
        $indexed = array();

        if ( empty( $carrier_options ) ) {
            $carrier_options = self::carrier_options();
        }

        if ( is_array( $saved_rows ) ) {
            foreach ( $saved_rows as $row ) {
                if ( empty( $row['carrier_slug'] ) || empty( $row['commune'] ) ) {
                    continue;
                }

                $carrier_slug = sanitize_title( $row['carrier_slug'] );
                $commune_key  = self::normalize_commune_name( $row['commune'] );
                $key          = $carrier_slug . '|' . $commune_key;

                $indexed[ $key ] = array(
                    'enabled' => empty( $row['enabled'] ) ? 'yes' : ( 'no' === $row['enabled'] ? 'no' : 'yes' ),
                    'cost'    => isset( $row['cost'] ) && '' !== $row['cost'] ? wc_format_decimal( $row['cost'] ) : '',
                );
            }
        }

        $rows = array();
        foreach ( $carrier_options as $carrier_slug => $carrier_label ) {
            $carrier_slug = sanitize_title( $carrier_slug );
            if ( '' === $carrier_slug ) {
                continue;
            }

            foreach ( $catalog as $row ) {
                $commune_key = self::normalize_commune_name( $row['commune'] );
                $key         = $carrier_slug . '|' . $commune_key;
                $saved       = isset( $indexed[ $key ] ) ? $indexed[ $key ] : array();

                $rows[] = array(
                    'enabled'       => isset( $saved['enabled'] ) ? $saved['enabled'] : 'yes',
                    'carrier_slug'  => $carrier_slug,
                    'carrier_label' => sanitize_text_field( $carrier_label ),
                    'region_code'   => $row['region_code'],
                    'region_name'   => $row['region_name'],
                    'commune'       => $row['commune'],
                    'cost'          => isset( $saved['cost'] ) ? $saved['cost'] : '',
                );
            }
        }

        return $rows;
    }

    public static function courier_rate_rows() {
        $rows = get_option( 'chileshippingfw_courier_rates', array() );
        return self::merge_courier_rates_with_catalog( is_array( $rows ) ? $rows : array(), self::carrier_options() );
    }

    public static function normalize_commune_name( $value ) {
        $value = remove_accents( wp_strip_all_tags( (string) $value ) );
        $value = strtolower( trim( $value ) );
        $value = preg_replace( '/\s+/', ' ', $value );
        return $value;
    }

    public static function total_communes() {
        return count( self::flat_communes() );
    }
}

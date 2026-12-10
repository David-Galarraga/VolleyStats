<?php

namespace Database\Seeders;

use Carbon\Carbon;

/**
 * Synthetic roster data for local/testing environments.
 */
final class VolleyballTestDataset
{
    public static function teams(): array
    {
        $groups = [
            ['category' => 'A', 'gender' => 'masculino', 'teams' => [
                'Club Vóley Los Aromos', 'Deportivo La Ribera', 'Asociación Vóley del Parque',
                'Estrella del Sur', 'Social y Deportivo El Ombú', 'Club Atlético La Estación',
                'Unión Vóley Gualeguaychú', 'Club Atlético Las Palmas',
            ]],
            ['category' => 'B', 'gender' => 'femenino', 'teams' => [
                'Club Vóley Las Acacias', 'Deportivo Costa del Uruguay', 'Club Social La Arboleda',
                'Vóley Las Moras', 'Unión Deportiva El Molino', 'Club Atlético Santa Rita',
                'Estrella de la Costanera', 'Las Flores Vóley',
            ]],
            ['category' => 'B', 'gender' => 'masculino', 'teams' => [
                'Club Vóley Los Ceibos', 'Deportivo Pueblo Nuevo', 'Club Atlético San Benito',
                'Social y Deportivo La Plaza', 'Vóley Paso del Tala', 'Unión Deportiva El Cardenal',
                'Club Atlético La Cañada', 'Club Vóley Los Tilos',
            ]],
            ['category' => 'C', 'gender' => 'femenino', 'teams' => [
                'Deportivo Las Camelias', 'Club Social El Jacarandá', 'Unión Vóley del Puerto',
                'Club Atlético La Querencia', 'Las Glicinas Vóley', 'Social y Deportivo El Ceibo',
                'Club Vóley Santa Elena', 'Deportivo La Esperanza',
            ]],
        ];

        $trainerFirstNames = ['Marcos', 'Esteban', 'Federico', 'Leandro', 'Pablo', 'Nicolás', 'Gustavo', 'Damián', 'Sergio', 'Andrés', 'Julián', 'Ramiro', 'Matías', 'Hernán'];
        $trainerSurnames = ['Almada', 'Barrera', 'Cabrera', 'Domínguez', 'Escobar', 'Falcón', 'Gaitán', 'Herrera', 'Ibarra', 'Juárez', 'Ledesma', 'Mansilla', 'Navarro', 'Ojeda', 'Pereyra', 'Quiroga', 'Roldán', 'Soria', 'Toledo', 'Urrutia', 'Varela', 'Wagner', 'Yáñez', 'Zárate', 'Arce', 'Benítez', 'Correa', 'Duarte', 'Ferreyra', 'Giménez', 'Luna', 'Medina', 'Paz', 'Romero', 'Suárez', 'Vega', 'Acosta', 'Bustamante', 'Farías', 'Godoy', 'Méndez', 'Peralta'];
        $delegateFirstNames = ['Cecilia', 'Gabriela', 'Lorena', 'Patricia', 'Verónica', 'Daniela', 'Silvia', 'Mariana', 'Claudia', 'Adriana', 'Mónica', 'Natalia', 'Carolina', 'Luciana'];
        $delegateSurnames = ['Aguirre', 'Barrios', 'Cardozo', 'Delgado', 'Espíndola', 'Franco', 'Galarza', 'Hidalgo', 'Iriarte', 'Jara', 'Klein', 'Leiva', 'Molina', 'Núñez', 'Ocampo', 'Ponce', 'Ramos', 'Salas', 'Tissera', 'Vidal', 'Acosta', 'Bustos', 'Cáceres', 'Díaz', 'Funes', 'Gómez', 'López', 'Márquez', 'Ortiz', 'Paredes', 'Rey', 'Sánchez', 'Tapia', 'Valdez', 'Zalazar', 'Alonso', 'Bravo', 'Castro', 'Dávalos', 'Luján', 'Montiel', 'Rivas', 'Sosa'];

        $rows = [];
        // Keep identities stable for the remaining teams after removing the
        // first eleven-team category from the seeded tournament.
        $trainerIndex = 11;
        $delegateIndex = 11;

        foreach ($groups as $group) {
            foreach ($group['teams'] as $teamName) {
                $trainerIndex++;
                $delegateIndex++;

                $rows[] = [
                    'name_team' => $teamName,
                    'city_team' => 'Gualeguaychú',
                    'category' => $group['category'],
                    'gender' => $group['gender'],
                    'trainer_name' => $trainerFirstNames[($trainerIndex - 2) % count($trainerFirstNames)].' '.$trainerSurnames[$trainerIndex - 2],
                    'trainer_dni' => null,
                    'trainer_birthdate' => Carbon::parse('1970-01-01')->addDays(($trainerIndex - 2) * 113)->toDateString(),
                    'delegate_name' => $delegateFirstNames[($delegateIndex - 1) % count($delegateFirstNames)].' '.$delegateSurnames[$delegateIndex - 1],
                    'delegate_email' => 'delegado.'.str_pad((string) $delegateIndex, 3, '0', STR_PAD_LEFT).'@example.test',
                    'delegate_phone' => '000000'.str_pad((string) $delegateIndex, 4, '0', STR_PAD_LEFT),
                ];
            }
        }

        return $rows;
    }

    public static function fictionalPlayerName(string $gender, int $index): string
    {
        $femaleGivenNames = ['Abril', 'Agustina', 'Camila', 'Candela', 'Carolina', 'Catalina', 'Clara', 'Emilia'];
        $femaleSurnames = ['Almada', 'Barrera', 'Cabrera', 'Domínguez', 'Escobar', 'Falcón', 'Gaitán', 'Herrera', 'Ibarra', 'Juárez', 'Ledesma', 'Mansilla', 'Navarro', 'Ojeda', 'Pereyra', 'Quiroga', 'Roldán', 'Soria', 'Toledo', 'Urrutia', 'Varela', 'Yáñez', 'Zárate', 'Arce', 'Benítez', 'Correa'];
        $maleGivenNames = ['Benjamín', 'Bruno', 'Franco', 'Joaquín', 'Lautaro', 'Mateo', 'Nicolás', 'Tomás'];
        $maleSurnames = ['Aguirre', 'Barrios', 'Cardozo', 'Delgado', 'Espíndola', 'Franco', 'Galarza', 'Hidalgo', 'Iriarte', 'Jara', 'Leiva', 'Molina', 'Núñez', 'Ocampo', 'Ponce', 'Ramos'];

        $givenNames = $gender === 'femenino' ? $femaleGivenNames : $maleGivenNames;
        $surnames = $gender === 'femenino' ? $femaleSurnames : $maleSurnames;
        $teamIndex = intdiv($index, 8);
        $playerPosition = $index % 8;
        $surnameIndex = ($teamIndex + ($playerPosition * 3)) % count($surnames);

        return $givenNames[$playerPosition].' '.$surnames[$surnameIndex];
    }

    public static function fictionalPlayerBirthdate(string $gender, int $index): string
    {
        $start = $gender === 'femenino' ? '2002-01-01' : '2003-01-01';

        return Carbon::parse($start)->addDays($index * 5)->toDateString();
    }
}

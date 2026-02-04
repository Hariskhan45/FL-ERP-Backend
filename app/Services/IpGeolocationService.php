<?php
// app/Services/IpGeolocationService.php
namespace App\Services;

use IP2Location\Database;

class IpGeolocationService
{
    protected $db;

    public function __construct()
    {
        // Path to the IP2Location BIN file
        $binFilePath = storage_path('app/ip2location/IP2LOCATION-LITE-DB1.BIN');
        $this->db = new Database($binFilePath, Database::FILE_IO);
    }

    public function getLocationFromIp($ip)
    {
        $records = $this->db->lookup($ip, Database::ALL);

        if ($records) {
            return [
                'ip' => $ip,
                'city' => $records['city_name'],
                'region' => $records['region_name'],
                'country' => $records['country_name'],
                'latitude' => $records['latitude'],
                'longitude' => $records['longitude'],
            ];
        }

        return null;
    }
}

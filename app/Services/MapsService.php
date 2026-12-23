<?php
declare(strict_types=1);
final class MapsService {
    public function route(float $originLat,float $originLng,float $destLat,float $destLng): array {
        if (abs($originLat)>90 || abs($destLat)>90 || abs($originLng)>180 || abs($destLng)>180) throw new InvalidArgumentException('إحداثيات غير صحيحة');
        $key=envv('GOOGLE_MAPS_SERVER_KEY');
        if (!$key) throw new RuntimeException('Google Routes API key is not configured');
        $payload=['origin'=>['location'=>['latLng'=>['latitude'=>$originLat,'longitude'=>$originLng]]],
            'destination'=>['location'=>['latLng'=>['latitude'=>$destLat,'longitude'=>$destLng]]],
            'travelMode'=>'DRIVE','routingPreference'=>'TRAFFIC_AWARE'];
        $ch=curl_init('https://routes.googleapis.com/directions/v2:computeRoutes');
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Goog-Api-Key: '.$key,'X-Goog-FieldMask: routes.duration,routes.distanceMeters'],CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_TIMEOUT=>15]);
        $raw=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
        if (!is_string($raw) || $status!==200) throw new RuntimeException('Google Routes request failed');
        $json=json_decode($raw,true); $route=$json['routes'][0]??null;
        if (!$route) throw new RuntimeException('No route returned');
        return ['distanceMeters'=>(int)$route['distanceMeters'],'durationMinutes'=>(int)ceil((float)rtrim($route['duration'],'s')/60)];
    }
}

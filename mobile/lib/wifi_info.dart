import 'dart:io';

import 'package:flutter/services.dart';

class WifiSnapshot {
  const WifiSnapshot({
    required this.available,
    required this.collectionStatus,
    required this.connectionState,
    required this.connectionStateStatus,
    required this.connectionStateSource,
    required this.rssiStatus,
    required this.rssiSource,
    required this.linkSpeedStatus,
    required this.linkSpeedSource,
    required this.frequencyStatus,
    required this.frequencySource,
    required this.bandStatus,
    required this.bandSource,
    this.rssiDbm,
    this.linkSpeedMbps,
    this.frequencyMhz,
    this.bandGhz,
  });

  final bool available;
  final String collectionStatus;
  final String connectionState;
  final String connectionStateStatus;
  final String connectionStateSource;
  final int? rssiDbm;
  final String rssiStatus;
  final String rssiSource;
  final int? linkSpeedMbps;
  final String linkSpeedStatus;
  final String linkSpeedSource;
  final int? frequencyMhz;
  final String frequencyStatus;
  final String frequencySource;
  final double? bandGhz;
  final String bandStatus;
  final String bandSource;

  factory WifiSnapshot.unavailable(
    String status, {
    String source = 'not_collected',
  }) {
    return WifiSnapshot(
      available: false,
      collectionStatus: status,
      connectionState: status == 'not_connected_to_wifi'
          ? 'not_connected'
          : 'unknown',
      connectionStateStatus: status == 'not_connected_to_wifi'
          ? 'available'
          : status,
      connectionStateSource: source,
      rssiStatus: status,
      rssiSource: source,
      linkSpeedStatus: status,
      linkSpeedSource: source,
      frequencyStatus: status,
      frequencySource: source,
      bandStatus: status,
      bandSource: source,
    );
  }

  factory WifiSnapshot.fromMap(Map<dynamic, dynamic> raw) {
    return WifiSnapshot(
      available: raw['available'] == true,
      collectionStatus: '${raw['collection_status'] ?? 'unavailable'}',
      connectionState: '${raw['connection_state'] ?? 'unknown'}',
      connectionStateStatus:
          '${raw['connection_state_status'] ?? 'unavailable'}',
      connectionStateSource:
          '${raw['connection_state_source'] ?? 'client_reported'}',
      rssiDbm: _asInt(raw['rssi_dbm']),
      rssiStatus: '${raw['rssi_status'] ?? 'unavailable'}',
      rssiSource: '${raw['rssi_source'] ?? 'client_reported'}',
      linkSpeedMbps: _asInt(raw['link_speed_mbps']),
      linkSpeedStatus: '${raw['link_speed_status'] ?? 'unavailable'}',
      linkSpeedSource: '${raw['link_speed_source'] ?? 'client_reported'}',
      frequencyMhz: _asInt(raw['frequency_mhz']),
      frequencyStatus: '${raw['frequency_status'] ?? 'unavailable'}',
      frequencySource: '${raw['frequency_source'] ?? 'client_reported'}',
      bandGhz: _asDouble(raw['band_ghz']),
      bandStatus: '${raw['band_status'] ?? 'unavailable'}',
      bandSource: '${raw['band_source'] ?? 'client_reported'}',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'available': available,
      'collection_status': collectionStatus,
      'connection_state': connectionState,
      'connection_state_status': connectionStateStatus,
      'connection_state_source': connectionStateSource,
      'rssi_dbm': rssiStatus == 'available' ? rssiDbm : null,
      'rssi_status': rssiStatus,
      'rssi_source': rssiSource,
      'link_speed_mbps': linkSpeedStatus == 'available' ? linkSpeedMbps : null,
      'link_speed_status': linkSpeedStatus,
      'link_speed_source': linkSpeedSource,
      'frequency_mhz': frequencyStatus == 'available' ? frequencyMhz : null,
      'frequency_status': frequencyStatus,
      'frequency_source': frequencySource,
      'band_ghz': bandStatus == 'available' ? bandGhz : null,
      'band_status': bandStatus,
      'band_source': bandSource,
      'ssid_collected': false,
      'bssid_collected': false,
    };
  }

  static int? _asInt(dynamic value) {
    if (value is int) {
      return value;
    }
    if (value is num) {
      return value.toInt();
    }
    return null;
  }

  static double? _asDouble(dynamic value) {
    if (value is num) {
      return value.toDouble();
    }
    return null;
  }
}

abstract class WifiCollector {
  Future<WifiSnapshot> collect();
}

class AndroidWifiCollector implements WifiCollector {
  AndroidWifiCollector({MethodChannel? channel})
    : _channel =
          channel ?? const MethodChannel('ci.moovafrica.moovconnect/wifi_info');

  final MethodChannel _channel;

  @override
  Future<WifiSnapshot> collect() async {
    try {
      if (!Platform.isAndroid) {
        return WifiSnapshot.unavailable(
          'unsupported',
          source: 'platform_not_android',
        );
      }
      final raw = await _channel.invokeMethod<dynamic>('collect');
      if (raw is Map) {
        final snapshot = WifiSnapshot.fromMap(raw);
        if (snapshot.toJson().containsKey('ssid') ||
            snapshot.toJson().containsKey('bssid')) {
          return WifiSnapshot.unavailable('error');
        }
        return snapshot;
      }
      return WifiSnapshot.unavailable('unavailable');
    } catch (_) {
      return WifiSnapshot.unavailable('error');
    }
  }
}

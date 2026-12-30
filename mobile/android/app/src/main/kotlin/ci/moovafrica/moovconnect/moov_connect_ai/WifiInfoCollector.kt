package ci.moovafrica.moovconnect.moov_connect_ai

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.net.wifi.WifiManager
import android.os.Build

class WifiInfoCollector(private val context: Context) {
    fun collect(): Map<String, Any?> {
        val result = basePayload()

        val networkGranted = granted(Manifest.permission.ACCESS_NETWORK_STATE)
        if (!networkGranted) {
            return unavailable(result, "permission_denied", "android_connectivity_manager")
        }

        val connectivity = context.getSystemService(Context.CONNECTIVITY_SERVICE) as ConnectivityManager
        val capabilities = connectivity.activeNetwork?.let { connectivity.getNetworkCapabilities(it) }
        val onWifi = capabilities?.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) == true

        result["connection_state"] = if (onWifi) "connected" else "not_connected"
        result["connection_state_status"] = "available"
        result["connection_state_source"] = "android_connectivity_manager"

        if (!onWifi) {
            return unavailable(result, "not_connected_to_wifi", "android_connectivity_manager")
        }

        if (!granted(Manifest.permission.ACCESS_WIFI_STATE)) {
            result["available"] = true
            result["collection_status"] = "permission_denied"
            markDetails(result, "permission_denied", "android_wifi_manager")
            return result
        }

        return try {
            val wifiManager = context.applicationContext.getSystemService(Context.WIFI_SERVICE) as WifiManager
            @Suppress("DEPRECATION")
            val info = wifiManager.connectionInfo
            if (info == null) {
                result["available"] = true
                result["collection_status"] = "unavailable"
                markDetails(result, "unavailable", "android_wifi_manager")
                return result
            }

            val rssi = info.rssi
            if (rssi in -120..0 && rssi != -127) {
                result["rssi_dbm"] = rssi
                result["rssi_status"] = "available"
                result["rssi_source"] = "android_wifi_manager"
            } else {
                result["rssi_status"] = "unavailable"
                result["rssi_source"] = "android_wifi_manager"
            }

            val linkSpeed = info.linkSpeed
            if (linkSpeed > 0) {
                result["link_speed_mbps"] = linkSpeed
                result["link_speed_status"] = "available"
                result["link_speed_source"] = "android_wifi_manager"
            } else {
                result["link_speed_status"] = "unavailable"
                result["link_speed_source"] = "android_wifi_manager"
            }

            val frequency = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) info.frequency else -1
            if (frequency > 0) {
                result["frequency_mhz"] = frequency
                result["frequency_status"] = "available"
                result["frequency_source"] = "android_wifi_manager"
                val band = bandFromFrequency(frequency)
                if (band != null) {
                    result["band_ghz"] = band
                    result["band_status"] = "available"
                    result["band_source"] = "android_wifi_manager"
                } else {
                    result["band_status"] = "unavailable"
                    result["band_source"] = "android_wifi_manager"
                }
            } else {
                result["frequency_status"] = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) "unavailable" else "unsupported"
                result["frequency_source"] = "android_wifi_manager"
                result["band_status"] = result["frequency_status"]
                result["band_source"] = "android_wifi_manager"
            }

            result["available"] = true
            result["collection_status"] = "collected"
            result
        } catch (_: SecurityException) {
            result["available"] = true
            result["collection_status"] = "permission_denied"
            markDetails(result, "permission_denied", "android_wifi_manager")
            result
        } catch (_: Exception) {
            result["available"] = true
            result["collection_status"] = "error"
            markDetails(result, "error", "android_wifi_manager")
            result
        }
    }

    private fun granted(permission: String): Boolean {
        return context.checkSelfPermission(permission) == PackageManager.PERMISSION_GRANTED
    }

    private fun basePayload(): MutableMap<String, Any?> {
        return mutableMapOf(
            "available" to false,
            "collection_status" to "not_collected",
            "connection_state" to "unknown",
            "connection_state_status" to "not_collected",
            "connection_state_source" to "not_collected",
            "rssi_dbm" to null,
            "rssi_status" to "not_collected",
            "rssi_source" to "not_collected",
            "link_speed_mbps" to null,
            "link_speed_status" to "not_collected",
            "link_speed_source" to "not_collected",
            "frequency_mhz" to null,
            "frequency_status" to "not_collected",
            "frequency_source" to "not_collected",
            "band_ghz" to null,
            "band_status" to "not_collected",
            "band_source" to "not_collected",
            "ssid_collected" to false,
            "bssid_collected" to false,
        )
    }

    private fun unavailable(
        result: MutableMap<String, Any?>,
        status: String,
        source: String,
    ): Map<String, Any?> {
        result["available"] = false
        result["collection_status"] = status
        if (status == "not_connected_to_wifi") {
            result["connection_state"] = "not_connected"
            result["connection_state_status"] = "available"
            result["connection_state_source"] = source
        } else {
            result["connection_state_status"] = status
            result["connection_state_source"] = source
        }
        markDetails(result, status, source)
        return result
    }

    private fun markDetails(result: MutableMap<String, Any?>, status: String, source: String) {
        result["rssi_dbm"] = null
        result["rssi_status"] = status
        result["rssi_source"] = source
        result["link_speed_mbps"] = null
        result["link_speed_status"] = status
        result["link_speed_source"] = source
        result["frequency_mhz"] = null
        result["frequency_status"] = status
        result["frequency_source"] = source
        result["band_ghz"] = null
        result["band_status"] = status
        result["band_source"] = source
    }

    private fun bandFromFrequency(frequencyMhz: Int): Double? {
        return when (frequencyMhz) {
            in 2400..2499 -> 2.4
            in 4900..5899 -> 5.0
            in 5925..7125 -> 6.0
            else -> null
        }
    }
}

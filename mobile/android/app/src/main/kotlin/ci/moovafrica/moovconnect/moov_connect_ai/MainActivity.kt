package ci.moovafrica.moovconnect.moov_connect_ai

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(
            flutterEngine.dartExecutor.binaryMessenger,
            "ci.moovafrica.moovconnect/wifi_info",
        ).setMethodCallHandler { call, result ->
            if (call.method == "collect") {
                result.success(WifiInfoCollector(applicationContext).collect())
            } else {
                result.notImplemented()
            }
        }
    }
}

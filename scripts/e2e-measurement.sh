#!/usr/bin/env bash
# Mesure réelle de bout en bout : Laravel -> jeton -> Go -> résultats -> Laravel.
# Aucun résultat n'est inventé : les débits, la latence et la variation du temps
# de réponse HTTP sont calculés à partir des transferts et des RTT HTTP observés.
# La perte de paquets reste non disponible : elle n'est pas déduite de HTTP/TCP.
set -euo pipefail

API_BASE_URL="${API_BASE_URL:-http://127.0.0.1:8000/api/v1}"
EMAIL="${DEMO_EMAIL:-abonne.demo@example.test}"
PASSWORD="${DEMO_ACCOUNT_PASSWORD:-DemoLocalOnly-2026!}"

login_json="$(curl -sS -X POST "$API_BASE_URL/auth/login" \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\",\"device_name\":\"e2e-local\",\"client\":\"mobile\"}")"

user_token="$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["token"] ?? "";' <<<"$login_json")"
if [[ -z "$user_token" ]]; then
  echo "Connexion impossible: $login_json" >&2
  exit 1
fi

session_json="$(curl -sS -X POST "$API_BASE_URL/tests" \
  -H "Authorization: Bearer $user_token" \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{}')"

session_id="$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["id"] ?? "";' <<<"$session_json")"
measurement_token="$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["measurement_token"] ?? "";' <<<"$session_json")"
server_id="$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["server"]["id"] ?? "";' <<<"$session_json")"
server_url="$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["server"]["base_url"] ?? "";' <<<"$session_json")"

if [[ -z "$session_id" || -z "$measurement_token" || -z "$server_url" ]]; then
  echo "Création de session impossible: $session_json" >&2
  exit 1
fi

auth_header="Authorization: Bearer $measurement_token"
curl -sS "$server_url/health" >/tmp/moov-measure-health.json
server_status="$(php -r '$j=json_decode(file_get_contents("/tmp/moov-measure-health.json"), true); echo $j["measurement_server_status"] ?? "unknown";')"
curl -sS -H "$auth_header" "$server_url/config" >/tmp/moov-measure-config.json

python3 - "$server_url" "$measurement_token" <<'PY'
import json, statistics, sys, time, urllib.request

base, token = sys.argv[1], sys.argv[2]
headers = {"Authorization": f"Bearer {token}", "Accept": "application/json"}

def get(path):
    req = urllib.request.Request(base + path, headers=headers)
    started = time.perf_counter()
    with urllib.request.urlopen(req, timeout=20) as resp:
        body = resp.read()
    elapsed_ms = (time.perf_counter() - started) * 1000
    return body, elapsed_ms

rtts = []
for i in range(10):
    _, elapsed = get(f"/ping?seq={i}")
    rtts.append(elapsed)

download_started = time.perf_counter()
req = urllib.request.Request(base + "/download?bytes=1048576", headers={"Authorization": f"Bearer {token}"})
with urllib.request.urlopen(req, timeout=30) as resp:
    downloaded = len(resp.read())
download_s = time.perf_counter() - download_started

payload = b"a" * 524288
upload_started = time.perf_counter()
req = urllib.request.Request(
    base + "/upload",
    data=payload,
    headers={"Authorization": f"Bearer {token}", "Content-Type": "application/octet-stream"},
    method="POST",
)
with urllib.request.urlopen(req, timeout=30) as resp:
    upload_body = json.loads(resp.read().decode())
upload_s = time.perf_counter() - upload_started
uploaded = int(upload_body["bytes_received"])

variation = None
if len(rtts) >= 2:
    variation = sum(abs(rtts[i] - rtts[i - 1]) for i in range(1, len(rtts))) / (len(rtts) - 1)

result = {
    "download_bytes": downloaded,
    "upload_bytes": uploaded,
    "download_mbps": round((downloaded * 8) / download_s / 1_000_000, 2),
    "upload_mbps": round((uploaded * 8) / upload_s / 1_000_000, 2),
    "rtt_ms": round(statistics.median(rtts), 2),
    "http_response_time_variation_ms": None if variation is None else round(variation, 2),
    "http_response_time_variation_available": variation is not None,
    "packet_loss_available": False,
    "packet_loss_pct": None,
    "rtts_ms": [round(x, 2) for x in rtts],
}
print(json.dumps(result))
open("/tmp/moov-measure-result.json", "w").write(json.dumps(result))
PY

started_at="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
finished_at="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
download_mbps="$(php -r 'echo json_decode(file_get_contents("/tmp/moov-measure-result.json"), true)["download_mbps"];')"
upload_mbps="$(php -r 'echo json_decode(file_get_contents("/tmp/moov-measure-result.json"), true)["upload_mbps"];')"
rtt_ms="$(php -r 'echo json_decode(file_get_contents("/tmp/moov-measure-result.json"), true)["rtt_ms"];')"
variation_ms="$(php -r '$j=json_decode(file_get_contents("/tmp/moov-measure-result.json"), true); echo $j["http_response_time_variation_ms"] === null ? "null" : $j["http_response_time_variation_ms"];')"
variation_available="$(php -r 'echo json_decode(file_get_contents("/tmp/moov-measure-result.json"), true)["http_response_time_variation_available"] ? "true" : "false";')"

results_payload="$(cat <<JSON
{
  "started_at": "$started_at",
  "finished_at": "$finished_at",
  "server_id": "$server_id",
  "measurement_token": "$measurement_token",
  "network": {
    "download_mbps": $download_mbps,
    "upload_mbps": $upload_mbps,
    "rtt_ms": $rtt_ms,
    "http_response_time_variation_ms": $variation_ms,
    "http_response_time_variation_available": $variation_available,
    "packet_loss_pct": null,
    "packet_loss_available": false,
    "packet_loss_unavailable_reason": "http_tcp_cannot_establish_packet_loss",
    "server_response_quality": "$server_status",
    "measurement_server_status": "$server_status",
    "measurement_server_status_source": "go_measurement_server"
  },
  "wifi": {
    "available": false,
    "collection_status": "unsupported",
    "connection_state": "unknown",
    "connection_state_status": "unsupported",
    "connection_state_source": "platform_not_android",
    "rssi_status": "unsupported",
    "link_speed_status": "unsupported",
    "frequency_status": "unsupported",
    "band_status": "unsupported",
    "ssid_collected": false,
    "bssid_collected": false
  },
  "conditions": {
    "connection_type": "local-e2e",
    "app_version": "0.3.1"
  }
}
JSON
)"

store_json="$(curl -sS -X POST "$API_BASE_URL/tests/$session_id/results" \
  -H "Authorization: Bearer $user_token" \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d "$results_payload")"

history_json="$(curl -sS "$API_BASE_URL/tests" \
  -H "Authorization: Bearer $user_token" \
  -H 'Accept: application/json')"

diagnosis_json="$(curl -sS "$API_BASE_URL/tests/$session_id/diagnosis" \
  -H "Authorization: Bearer $user_token" \
  -H 'Accept: application/json')"

echo "SESSION=$session_id"
echo "SERVER=$server_url"
echo "MEASUREMENT=$(cat /tmp/moov-measure-result.json)"
echo "STORE=$store_json"
echo "HISTORY_TOTAL=$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["meta"]["total"] ?? "";' <<<"$history_json")"
echo "PACKET_LOSS_LABEL=$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["measurement"]["packet_loss_label"] ?? "";' <<<"$store_json")"
echo "IS_SIMULATED=$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo json_encode($j["data"]["measurement"]["is_simulated"] ?? null);' <<<"$store_json")"
echo "DIAGNOSIS=$diagnosis_json"
echo "CONCLUSION=$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["conclusion_code"] ?? "";' <<<"$diagnosis_json")"
echo "DIAGNOSIS_PACKET_LOSS=$(php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["packet_loss_label"] ?? "";' <<<"$diagnosis_json")"

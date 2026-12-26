#include <WiFi.h>
#include <HTTPClient.h>
#include <SPI.h>
#include <Wire.h>
#include <MFRC522.h>
#include <LiquidCrystal_I2C.h>
#include <PubSubClient.h>
#include <ArduinoJson.h>
#include <esp_task_wdt.h>
#include "config.h"

MFRC522 rfid(PIN_RC522_SS, PIN_RC522_RST);
LiquidCrystal_I2C lcd(LCD_ADDRESS, 16, 2);
WiFiClient espClient;
PubSubClient mqtt(espClient);

const String URL_AKSES     = String(SERVER_BASE) + "/api/akses.php";
const String URL_HEARTBEAT = String(SERVER_BASE) + "/api/heartbeat.php";
const String TOPIK_HASIL   = String("smartgym/akses/") + DEVICE_ID + "/hasil";

// Status verifikasi yang sedang berjalan
bool waiting = false;
String pendingUid = "";
unsigned long pendingSince = 0;
String httpStatus, httpNama, httpPesan;

// Status tampilan & perangkat
String lastUid = "";
unsigned long lastUidTime = 0, resultShownAt = 0, lastActivity = 0;
bool showingResult = false;
bool idleShownOnline = false, idleShown = false;
unsigned long lastWifiTry = 0, lastMqttTry = 0, lastHeartbeat = 0, lastLedToggle = 0;

// ------------------------------------------------------------ buzzer & LED
void buzzerOn()  { digitalWrite(PIN_BUZZER, BUZZER_ACTIVE_LOW ? LOW : HIGH); }
void buzzerOff() { digitalWrite(PIN_BUZZER, BUZZER_ACTIVE_LOW ? HIGH : LOW); }
void beep(int times, int onMs, int offMs) {
  for (int i = 0; i < times; i++) {
    buzzerOn(); delay(onMs); buzzerOff();
    if (i < times - 1) delay(offMs);
  }
}

bool online() { return WiFi.status() == WL_CONNECTED; }

void updateLed() {
  if (online() && mqtt.connected()) { digitalWrite(PIN_LED, HIGH); return; }
  if (millis() - lastLedToggle > 500) {          // berkedip saat ada gangguan
    lastLedToggle = millis();
    digitalWrite(PIN_LED, !digitalRead(PIN_LED));
  }
}

// ------------------------------------------------------------ LCD
void lcdPrint(const String &l1, const String &l2) {
  lcd.clear();
  lcd.setCursor(0, 0); lcd.print(l1.substring(0, 16));
  lcd.setCursor(0, 1); lcd.print(l2.substring(0, 16));
}

void showIdle() {
  showingResult = false;
  idleShown = true;
  idleShownOnline = online();
  if (idleShownOnline) lcdPrint("  SMART GYM", "Tempel kartu...");
  else                 lcdPrint("  SMART GYM", "Wi-Fi terputus");
}

void showResult(const String &status, const String &nama, const String &pesan) {
  waiting = false;
  if (status == "diterima") {
    lcdPrint("Selamat datang", nama.length() ? nama : pesan);
    beep(1, 250, 0);                   // 1 bunyi panjang = diterima
  } else {
    lcdPrint("AKSES DITOLAK", pesan);
    beep(3, 100, 100);                 // 3 bunyi pendek = ditolak
  }
  showingResult = true;
  resultShownAt = millis();
}

void showError(const String &l1, const String &l2) {
  waiting = false;
  lcdPrint(l1, l2);
  beep(2, 300, 150);                   // 2 bunyi panjang = gangguan
  showingResult = true;
  resultShownAt = millis();
}

// ------------------------------------------------------------ Wi-Fi & MQTT (tanpa blocking)
void maintainWifi() {
  if (online()) return;
  if (millis() - lastWifiTry < 10000) return;    // coba ulang tiap 10 detik
  lastWifiTry = millis();
  Serial.println("[WiFi] menyambung ulang...");
  WiFi.disconnect();
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
}

void onMqttMessage(char *topic, byte *payload, unsigned int length) {
  JsonDocument doc;
  if (deserializeJson(doc, payload, length)) return;
  String uid = doc["uid"] | "";
  if (!waiting || uid != pendingUid) return;     // hanya hasil untuk kartu yang sedang diproses
  showResult(doc["status"] | "ditolak", doc["nama"] | "", doc["pesan"] | "");
}

void maintainMqtt() {
  if (!online() || mqtt.connected()) return;
  if (millis() - lastMqttTry < 5000) return;
  lastMqttTry = millis();
  String clientId = String("smartgym-") + DEVICE_ID;
  if (mqtt.connect(clientId.c_str(), MQTT_USER, MQTT_PASS)) {
    mqtt.subscribe(TOPIK_HASIL.c_str(), 1);
    Serial.println("[MQTT] terhubung, subscribe " + TOPIK_HASIL);
  } else {
    Serial.printf("[MQTT] gagal, rc=%d\n", mqtt.state());
  }
}

// ------------------------------------------------------------ HTTP
int postJson(const String &url, const String &body, String &resp) {
  WiFiClient httpClient;                         // koneksi terpisah dari MQTT
  HTTPClient http;
  http.begin(httpClient, url);
  http.setTimeout(5000);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("X-Device-Token", DEVICE_TOKEN);
  int code = http.POST(body);
  resp = code > 0 ? http.getString() : "";
  http.end();
  return code;
}

bool sendUid(const String &uid) {
  if (!online()) { showError("Wi-Fi terputus", "Coba lagi nanti"); return false; }

  JsonDocument req;
  req["uid"] = uid;
  req["device_id"] = DEVICE_ID;
  String body, resp;
  serializeJson(req, body);

  esp_task_wdt_reset();
  int code = postJson(URL_AKSES, body, resp);
  Serial.printf("[HTTP] %d %s\n", code, resp.c_str());

  if (code <= 0)   { showError("Server tidak", "terhubung");     return false; }
  if (code == 401) { showError("Token perangkat", "salah");      return false; }
  if (code == 429) { showError("Terlalu banyak", "coba lagi");   return false; }
  if (code >= 500) { showError("Server error", String(code));    return false; }

  JsonDocument doc;
  if (!deserializeJson(doc, resp)) {
    httpStatus = doc["status"] | "ditolak";
    httpNama   = doc["nama"] | "";
    httpPesan  = doc["pesan"] | "";
  } else {
    httpStatus = "ditolak"; httpNama = ""; httpPesan = "Respons tdk valid";
  }

  // Tanpa MQTT tidak perlu menunggu: langsung pakai respons HTTP
  if (!mqtt.connected()) { showResult(httpStatus, httpNama, httpPesan); return false; }
  return true;
}

void sendHeartbeat() {
  if (!online() || millis() - lastHeartbeat < HEARTBEAT_MS) return;
  lastHeartbeat = millis();
  JsonDocument doc;
  doc["device_id"] = DEVICE_ID;
  doc["jenis"] = "akses";
  doc["ip"] = WiFi.localIP().toString();
  JsonObject info = doc["info"].to<JsonObject>();
  info["fw"] = FW_VERSION;
  info["rssi"] = WiFi.RSSI();
  info["uptime_s"] = millis() / 1000;
  info["heap"] = ESP.getFreeHeap();
  info["mqtt"] = mqtt.connected();
  String body, resp;
  serializeJson(doc, body);
  int code = postJson(URL_HEARTBEAT, body, resp);
  Serial.printf("[HEARTBEAT] %d\n", code);
}

// ------------------------------------------------------------ watchdog
void setupWatchdog() {
#if ESP_ARDUINO_VERSION_MAJOR >= 3
  esp_task_wdt_config_t cfg = { .timeout_ms = WDT_TIMEOUT_S * 1000, .idle_core_mask = 0, .trigger_panic = true };
  if (esp_task_wdt_reconfigure(&cfg) != ESP_OK) esp_task_wdt_init(&cfg);   // core 3.x sudah menyalakan TWDT
#else
  esp_task_wdt_init(WDT_TIMEOUT_S, true);
#endif
  esp_task_wdt_add(NULL);
}

// ------------------------------------------------------------ setup
void setup() {
  Serial.begin(115200);
  pinMode(PIN_BUZZER, OUTPUT);
  pinMode(PIN_LED, OUTPUT);
  buzzerOff();

  Wire.begin(PIN_I2C_SDA, PIN_I2C_SCL);
  lcd.init();
  lcd.backlight();
  lcdPrint("  SMART GYM", "v" FW_VERSION " memulai");

  SPI.begin();
  rfid.PCD_Init();
  byte versi = rfid.PCD_ReadRegister(MFRC522::VersionReg);
  Serial.printf("[RC522] versi: 0x%02X\n", versi);
  if (versi == 0x00 || versi == 0xFF) {
    lcdPrint("RFID tdk terbaca", "Cek kabel RC522");
    beep(4, 150, 150);
    delay(3000);
  }

  WiFi.mode(WIFI_STA);
  WiFi.setHostname(DEVICE_ID);
  WiFi.setAutoReconnect(true);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  lastWifiTry = millis();
  unsigned long t0 = millis();
  lcdPrint("Menghubungkan", "Wi-Fi...");
  while (!online() && millis() - t0 < 15000) delay(250);
  if (online()) Serial.println("[WiFi] IP: " + WiFi.localIP().toString());

  mqtt.setServer(MQTT_HOST, MQTT_PORT);
  mqtt.setCallback(onMqttMessage);
  mqtt.setKeepAlive(30);
  mqtt.setBufferSize(512);
  maintainMqtt();

  setupWatchdog();
  showIdle();
  beep(1, 80, 0);
  lastActivity = millis();
  lastHeartbeat = millis() - HEARTBEAT_MS + 3000;   // heartbeat pertama 3 detik setelah menyala
}

// ------------------------------------------------------------ loop
void loop() {
  esp_task_wdt_reset();
  maintainWifi();
  maintainMqtt();
  mqtt.loop();
  updateLed();
  sendHeartbeat();

  // Hasil MQTT tidak datang -> pakai respons HTTP
  if (waiting && millis() - pendingSince > MQTT_WAIT_MS) {
    Serial.println("[INFO] MQTT timeout, memakai respons HTTP");
    showResult(httpStatus, httpNama, httpPesan);
  }

  // Kembali ke tampilan awal; perbarui bila status Wi-Fi berubah
  if (showingResult && millis() - resultShownAt > RESULT_SHOW_MS) showIdle();
  if (!showingResult && !waiting && idleShown && idleShownOnline != online()) showIdle();

  // Restart terjadwal saat idle (menjaga memori tetap bersih)
  if (millis() > RESTART_HARIAN_MS && !waiting && millis() - lastActivity > 60000) {
    Serial.println("[INFO] restart terjadwal");
    delay(100);
    ESP.restart();
  }

  if (waiting) return;
  if (!rfid.PICC_IsNewCardPresent() || !rfid.PICC_ReadCardSerial()) return;

  String uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(rfid.uid.uidByte[i], HEX);
  }
  uid.toUpperCase();
  rfid.PICC_HaltA();
  rfid.PCD_StopCrypto1();

  if (uid == lastUid && millis() - lastUidTime < SAME_CARD_MS) return;   // cegah baca ganda
  lastUid = uid;
  lastUidTime = millis();
  lastActivity = millis();

  Serial.println("[RFID] UID: " + uid);
  lcdPrint("Memeriksa...", uid);

  if (sendUid(uid)) {
    pendingUid = uid;
    pendingSince = millis();
    waiting = true;
  }
}

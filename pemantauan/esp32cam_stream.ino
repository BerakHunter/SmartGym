
#include "esp_camera.h"
#include <WiFi.h>
#include <ESPmDNS.h>
#include "esp_http_server.h"

#define FW_VERSION "1.1.0"

// ---------------- KONFIGURASI ----------------
const char *WIFI_SSID     = "";
const char *WIFI_PASSWORD = "";
const char *HOSTNAME      = "";
const char *STREAM_KEY    = "";

// IP tetap
#define USE_STATIC_IP false
IPAddress local_IP(192, 168, 1, 50);
IPAddress gateway(192, 168, 1, 1);
IPAddress subnet(255, 255, 255, 0);

// ---------------- PIN KAMERA AI-THINKER ----------------
#define PWDN_GPIO_NUM     32
#define RESET_GPIO_NUM    -1
#define XCLK_GPIO_NUM      0
#define SIOD_GPIO_NUM     26
#define SIOC_GPIO_NUM     27
#define Y9_GPIO_NUM       35
#define Y8_GPIO_NUM       34
#define Y7_GPIO_NUM       39
#define Y6_GPIO_NUM       36
#define Y5_GPIO_NUM       21
#define Y4_GPIO_NUM       19
#define Y3_GPIO_NUM       18
#define Y2_GPIO_NUM        5
#define VSYNC_GPIO_NUM    25
#define HREF_GPIO_NUM     23
#define PCLK_GPIO_NUM     22
#define LED_FLASH_GPIO     4

#define PART_BOUNDARY "123456789000000000000987654321"
static const char *STREAM_CONTENT_TYPE = "multipart/x-mixed-replace;boundary=" PART_BOUNDARY;
static const char *STREAM_BOUNDARY = "\r\n--" PART_BOUNDARY "\r\n";
static const char *STREAM_PART = "Content-Type: image/jpeg\r\nContent-Length: %u\r\n\r\n";

httpd_handle_t statusServer = NULL;
httpd_handle_t streamServer = NULL;
volatile int penonton = 0;
volatile int gagalFrame = 0;
unsigned long frameTerkirim = 0;

// ---------------- HANDLER VIDEO (port 81) ----------------
static bool kunciValid(httpd_req_t *req) {
  if (strlen(STREAM_KEY) == 0) return true;
  char query[96] = {0}, key[64] = {0};
  if (httpd_req_get_url_query_str(req, query, sizeof(query)) != ESP_OK) return false;
  if (httpd_query_key_value(query, "key", key, sizeof(key)) != ESP_OK) return false;
  return strcmp(key, STREAM_KEY) == 0;
}

static esp_err_t stream_handler(httpd_req_t *req) {
  if (!kunciValid(req)) {
    httpd_resp_set_status(req, "403 Forbidden");
    return httpd_resp_send(req, "Kunci video salah", HTTPD_RESP_USE_STRLEN);
  }
  char part_buf[64];
  esp_err_t res = httpd_resp_set_type(req, STREAM_CONTENT_TYPE);
  if (res != ESP_OK) return res;
  penonton = penonton + 1;
  Serial.println("[STREAM] penonton terhubung");

  while (true) {
    camera_fb_t *fb = esp_camera_fb_get();
    if (!fb) {
      gagalFrame = gagalFrame + 1;
      Serial.println("[CAM] gagal mengambil frame");
      if (gagalFrame > 20) { res = ESP_FAIL; break; }
      delay(50);
      continue;
    }
    gagalFrame = 0;
    size_t hlen = snprintf(part_buf, sizeof(part_buf), STREAM_PART, fb->len);
    res = httpd_resp_send_chunk(req, STREAM_BOUNDARY, strlen(STREAM_BOUNDARY));
    if (res == ESP_OK) res = httpd_resp_send_chunk(req, part_buf, hlen);
    if (res == ESP_OK) res = httpd_resp_send_chunk(req, (const char *)fb->buf, fb->len);
    esp_camera_fb_return(fb);           // frame langsung dilepas, tidak disimpan
    if (res != ESP_OK) break;           // klien terputus
    frameTerkirim++;
  }
  penonton = penonton - 1;
  Serial.println("[STREAM] penonton terputus");
  return res;
}

// ---------------- HANDLER STATUS (port 80) ----------------
static esp_err_t status_handler(httpd_req_t *req) {
  char buf[256];
  snprintf(buf, sizeof(buf),
           "{\"device\":\"%s\",\"fw\":\"%s\",\"ip\":\"%s\",\"rssi\":%d,\"uptime_s\":%lu,"
           "\"penonton\":%d,\"frame_terkirim\":%lu,\"heap\":%u,\"psram\":%s}",
           HOSTNAME, FW_VERSION, WiFi.localIP().toString().c_str(), WiFi.RSSI(), millis() / 1000,
           penonton, frameTerkirim, ESP.getFreeHeap(), psramFound() ? "true" : "false");
  httpd_resp_set_type(req, "application/json");
  return httpd_resp_send(req, buf, strlen(buf));
}

void startServers() {
  httpd_config_t config = HTTPD_DEFAULT_CONFIG();
  config.server_port = 80;
  config.ctrl_port = 32768;
  httpd_uri_t status_uri = { .uri = "/status", .method = HTTP_GET, .handler = status_handler, .user_ctx = NULL };
  if (httpd_start(&statusServer, &config) == ESP_OK) httpd_register_uri_handler(statusServer, &status_uri);

  config.server_port = 81;
  config.ctrl_port = 32769;
  httpd_uri_t stream_uri = { .uri = "/stream", .method = HTTP_GET, .handler = stream_handler, .user_ctx = NULL };
  if (httpd_start(&streamServer, &config) == ESP_OK) httpd_register_uri_handler(streamServer, &stream_uri);
}

// ---------------- KAMERA ----------------
bool initCamera() {
  camera_config_t config;
  config.ledc_channel = LEDC_CHANNEL_0;
  config.ledc_timer   = LEDC_TIMER_0;
  config.pin_d0 = Y2_GPIO_NUM; config.pin_d1 = Y3_GPIO_NUM; config.pin_d2 = Y4_GPIO_NUM; config.pin_d3 = Y5_GPIO_NUM;
  config.pin_d4 = Y6_GPIO_NUM; config.pin_d5 = Y7_GPIO_NUM; config.pin_d6 = Y8_GPIO_NUM; config.pin_d7 = Y9_GPIO_NUM;
  config.pin_xclk = XCLK_GPIO_NUM; config.pin_pclk = PCLK_GPIO_NUM;
  config.pin_vsync = VSYNC_GPIO_NUM; config.pin_href = HREF_GPIO_NUM;
  config.pin_sccb_sda = SIOD_GPIO_NUM; config.pin_sccb_scl = SIOC_GPIO_NUM;
  config.pin_pwdn = PWDN_GPIO_NUM; config.pin_reset = RESET_GPIO_NUM;
  config.xclk_freq_hz = 10000000;            // 10 MHz: lebih stabil, mengurangi FB-OVF
  config.pixel_format = PIXFORMAT_JPEG;
  config.grab_mode = CAMERA_GRAB_LATEST;     // selalu kirim frame terbaru
  if (psramFound()) {
    config.frame_size = FRAMESIZE_VGA;       // 640x480, sesuai masukan YOLOv8n
    config.jpeg_quality = 15;
    config.fb_count = 2;
    config.fb_location = CAMERA_FB_IN_PSRAM;
  } else {
    config.frame_size = FRAMESIZE_QVGA;
    config.jpeg_quality = 15;
    config.fb_count = 1;
    config.fb_location = CAMERA_FB_IN_DRAM;
  }
  if (esp_camera_init(&config) != ESP_OK) return false;

  sensor_t *s = esp_camera_sensor_get();
  s->set_whitebal(s, 1);
  s->set_exposure_ctrl(s, 1);
  s->set_gain_ctrl(s, 1);
  return true;
}

// ---------------- SETUP ----------------
void setup() {
  Serial.begin(115200);
  pinMode(LED_FLASH_GPIO, OUTPUT);
  digitalWrite(LED_FLASH_GPIO, LOW);         // LED flash tidak dipakai

  if (!initCamera()) {
    Serial.println("Kamera gagal diinisialisasi. Cek kabel pita kamera. Restart 5 detik lagi.");
    delay(5000);
    ESP.restart();
  }

  WiFi.mode(WIFI_STA);
  WiFi.setSleep(false);                      // video lebih stabil
  WiFi.setHostname(HOSTNAME);
  WiFi.setAutoReconnect(true);
  if (USE_STATIC_IP) WiFi.config(local_IP, gateway, subnet, gateway);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  Serial.print("Menghubungkan Wi-Fi");
  unsigned long t0 = millis();
  while (WiFi.status() != WL_CONNECTED) {
    delay(500); Serial.print(".");
    if (millis() - t0 > 30000) { Serial.println("\nWi-Fi gagal, restart"); ESP.restart(); }
  }
  Serial.println();

  if (MDNS.begin(HOSTNAME)) MDNS.addService("http", "tcp", 80);
  startServers();

  String ip = WiFi.localIP().toString();
  Serial.println("Status : http://" + ip + "/status");
  if (strlen(STREAM_KEY)) Serial.println("Video  : http://" + ip + ":81/stream?key=" + STREAM_KEY);
  else                    Serial.println("Video  : http://" + ip + ":81/stream");
}

// ---------------- LOOP ----------------
void loop() {
  static unsigned long lostSince = 0;
  if (WiFi.status() != WL_CONNECTED) {
    if (lostSince == 0) lostSince = millis();
    if (millis() - lostSince > 60000) { Serial.println("Wi-Fi putus > 60 dtk, restart"); ESP.restart(); }
  } else {
    lostSince = 0;
  }

  if (gagalFrame > 20) { Serial.println("Kamera bermasalah, restart"); delay(100); ESP.restart(); }

  // Restart terjadwal tiap 24 jam ketika tidak ada yang menonton
  if (millis() > 86400000UL && penonton == 0) ESP.restart();

  delay(1000);
}

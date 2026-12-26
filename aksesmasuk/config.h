#pragma once

#define FW_VERSION      "1.2.0"


#define WIFI_SSID       "agungrama"
#define WIFI_PASSWORD   "agungrama" 


#define SERVER_BASE     "http://172.20.10.2/smartgym"  
#define DEVICE_TOKEN    "80789c699ff07ad625e4bc831c15cc07" 
#define DEVICE_ID       "pintu-1" 

#define MQTT_HOST       "172.20.10.2"
#define MQTT_PORT       1883
#define MQTT_USER       "pintu-1"
#define MQTT_PASS       "smartgym-pintu1"



#define PIN_RC522_SS    5    
#define PIN_RC522_RST   4

#define PIN_I2C_SDA     21
#define PIN_I2C_SCL     22
#define PIN_BUZZER      25
#define PIN_LED         2   

#define LCD_ADDRESS     0x27
#define BUZZER_ACTIVE_LOW false 


#define MQTT_WAIT_MS      3000 
#define SAME_CARD_MS      3000 
#define RESULT_SHOW_MS    3000
#define HEARTBEAT_MS      60000 
#define WDT_TIMEOUT_S     30 
#define RESTART_HARIAN_MS 86400000UL 

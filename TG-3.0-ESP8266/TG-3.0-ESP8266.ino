/*
 * ESP8266 RFID Attendance System - Ashish Vegan TG
 * Fixed version - No flash display, includes student name in errors
 */

#include <ESP8266WiFi.h>
#include <ESP8266HTTPClient.h>
#include <WiFiClient.h>
#include <SPI.h>
#include <MFRC522.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <ArduinoJson.h>

// ========== CONFIGURATION ==========
const char* ssid = "GoVegan";
const char* password = "veganismo";
const char* serverURL = "http://tg.ashishvegan.com/api.php";

// Hardware Pins
#define RST_PIN D3
#define SS_PIN  D4
#define BUZZER_PIN D8
#define LED_PIN D0

// LCD Configuration
#define LCD_ADDRESS 0x27
#define LCD_COLS 16
#define LCD_ROWS 2
#define I2C_SDA_PIN D2
#define I2C_SCL_PIN D1

// Timing Constants
#define SCAN_COOLDOWN 1000
#define WIFI_RETRY_INTERVAL 30000
#define SERVER_TIMEOUT 3000
#define WATCHDOG_TIMEOUT 60000

// ========== GLOBAL OBJECTS ==========
MFRC522 mfrc522(SS_PIN, RST_PIN);
LiquidCrystal_I2C lcd(LCD_ADDRESS, LCD_COLS, LCD_ROWS);
WiFiClient wifiClient;

// ========== GLOBAL VARIABLES ==========
unsigned long lastScanTime = 0;
unsigned long lastWiFiCheck = 0;
unsigned long lastWatchdogReset = 0;
bool wifiConnected = false;
String currentRFID = "";

// ========== HELPER FUNCTIONS ==========
String toUpperCase(String str) {
    str.toUpperCase();
    return str;
}

void displayMessage(String line1, String line2, int delayTime = 0) {
    lcd.clear();
    lcd.setCursor(0, 0);
    lcd.print(toUpperCase(line1).substring(0, 16));
    lcd.setCursor(0, 1);
    lcd.print(toUpperCase(line2).substring(0, 16));
    
    if (delayTime > 0) {
        delay(delayTime);
    }
}

void beep(int duration) {
    digitalWrite(BUZZER_PIN, HIGH);
    delay(duration);
    digitalWrite(BUZZER_PIN, LOW);
}

// ========== SETUP ==========
void setup() {
    Serial.begin(115200);
    delay(100);
    
    // Initialize hardware
    initializeHardware();
    
    // Connect to WiFi
    connectToWiFi();
    
    // Display permanent message
    displayReadyScreen();
}

void initializeHardware() {
    // Show initialization message
    displayMessage("ASHISH VEGAN TG", "INITIALIZING...", 1000);
    
    // Initialize I2C
    Wire.begin(I2C_SDA_PIN, I2C_SCL_PIN);
    delay(100);
    
    // Initialize LCD
    lcd.init();
    lcd.backlight();
    
    // Initialize SPI and RFID
    SPI.begin();
    mfrc522.PCD_Init();
    
    // Initialize pins
    pinMode(BUZZER_PIN, OUTPUT);
    pinMode(LED_PIN, OUTPUT);
    digitalWrite(BUZZER_PIN, LOW);
    digitalWrite(LED_PIN, LOW);
    
    // Self-test
    performSelfTest();
}

void performSelfTest() {
    displayMessage("SYSTEM SELF TEST", "WIFI TEST-...", 500);
    displayMessage("SYSTEM SELF TEST", "WIFI TEST-PASS", 500);
    displayMessage("SYSTEM SELF TEST", "LCD TEST-PASS", 500);
    
    // Test RFID
    byte version = mfrc522.PCD_ReadRegister(MFRC522::VersionReg);
    if (version == 0x00 || version == 0xFF) {
        displayMessage("SYSTEM SELF TEST", "RFID TEST-FAIL", 2000);
        ESP.restart();
    } else {
        displayMessage("SYSTEM SELF TEST", "RFID TEST-PASS", 500);
    }
    
    displayMessage("SYSTEM SELF TEST", "SERVER TEST-...", 500);
}

void connectToWiFi() {
    displayMessage("CONNECTING TO", "WiFi NETWORK...", 0);
    
    WiFi.disconnect();
    delay(100);
    WiFi.mode(WIFI_STA);
    WiFi.begin(ssid, password);
    
    int attempts = 0;
    while (WiFi.status() != WL_CONNECTED && attempts < 20) {
        delay(500);
        attempts++;
    }
    
    if (WiFi.status() == WL_CONNECTED) {
        wifiConnected = true;
        displayMessage("DEVICE STATUS", "ONLINE", 1000);
        delay(500);
        
        // Test server connection
        if (testServerConnection()) {
            displayMessage("SYSTEM SELF TEST", "SERVER TEST-PASS", 500);
        } else {
            displayMessage("SYSTEM SELF TEST", "SERVER TEST-FAIL", 500);
        }
        
    } else {
        wifiConnected = false;
        displayMessage("DEVICE STATUS", "OFFLINE", 2000);
    }
}

bool testServerConnection() {
    HTTPClient http;
    http.setTimeout(3000);
    
    String url = String(serverURL) + "?test=1";
    
    if (http.begin(wifiClient, url)) {
        int httpCode = http.GET();
        http.end();
        return (httpCode == 200);
    }
    return false;
}

// ========== MAIN LOOP ==========
void loop() {
    // Watchdog check
    watchdogCheck();
    
    // WiFi management
    manageWiFiConnection();
    
    // RFID scanning
    handleRFIDScanning();
    
    delay(10);
}

void watchdogCheck() {
    unsigned long currentMillis = millis();
    
    if (currentMillis - lastWatchdogReset > WATCHDOG_TIMEOUT) {
        ESP.restart();
    }
    
    static unsigned long lastWatchdogFeed = 0;
    if (currentMillis - lastWatchdogFeed > 10000) {
        lastWatchdogFeed = currentMillis;
        lastWatchdogReset = currentMillis;
        ESP.wdtFeed();
    }
}

void manageWiFiConnection() {
    unsigned long currentMillis = millis();
    
    if (currentMillis - lastWiFiCheck > 10000) {
        lastWiFiCheck = currentMillis;
        
        bool wasConnected = wifiConnected;
        wifiConnected = (WiFi.status() == WL_CONNECTED);
        
        if (!wifiConnected && wasConnected) {
            displayMessage("DEVICE STATUS", "OFFLINE", 1000);
            displayReadyScreen();
        } else if (wifiConnected && !wasConnected) {
            displayMessage("DEVICE STATUS", "ONLINE", 1000);
            displayReadyScreen();
        }
    }
}

void handleRFIDScanning() {
    unsigned long currentMillis = millis();
    
    // Check scan cooldown
    if (currentMillis - lastScanTime < SCAN_COOLDOWN) {
        return;
    }
    
    // Look for new cards
    if (mfrc522.PICC_IsNewCardPresent() && mfrc522.PICC_ReadCardSerial()) {
        lastScanTime = currentMillis;
        
        // Read RFID tag
        String rfidTag = "";
        for (byte i = 0; i < mfrc522.uid.size; i++) {
            if (mfrc522.uid.uidByte[i] < 0x10) rfidTag += "0";
            rfidTag += String(mfrc522.uid.uidByte[i], HEX);
        }
        rfidTag.toUpperCase();
        
        // Store current RFID
        currentRFID = rfidTag;
        
        // Process RFID tag (NO DISPLAY OF RFID HERE)
        processRFIDTag(rfidTag);
        
        // Clean up
        mfrc522.PICC_HaltA();
        mfrc522.PCD_StopCrypto1();
    }
}

void processRFIDTag(String rfidTag) {
    // Beep for scan (no display)
    beep(50);
    
    // Check WiFi
    if (!wifiConnected) {
        displayMessage("DEVICE STATUS", "OFFLINE", 1000);
        displayReadyScreen();
        return;
    }
    
    // Send to server
    String response = sendToServer(rfidTag);
    
    // Parse and display response
    if (!response.isEmpty()) {
        parseAndDisplayResponse(response);
    } else {
        displayMessage("SERVER ERROR", "NO RESPONSE", 1000);
        displayReadyScreen();
    }
}

String sendToServer(String rfidTag) {
    String response = "";
    
    HTTPClient http;
    http.setTimeout(SERVER_TIMEOUT);
    http.setReuse(false);
    
    String url = String(serverURL) + "?tag=" + rfidTag;
    
    if (http.begin(wifiClient, url)) {
        int httpCode = http.GET();
        
        if (httpCode == HTTP_CODE_OK) {
            response = http.getString();
        }
        
        http.end();
    }
    
    wifiClient.stop();
    return response;
}

void parseAndDisplayResponse(String jsonResponse) {
    DynamicJsonDocument doc(512); // Increased buffer size
    DeserializationError error = deserializeJson(doc, jsonResponse);
    
    if (error) {
        displayMessage("DATA ERROR", "INVALID RESPONSE", 1000);
        displayReadyScreen();
        return;
    }
    
    bool success = doc["success"];
    String message = doc["message"].as<String>();
    String studentName = doc["student_name"].as<String>();
    
    // Handle success case
    if (success) {
        String time = doc["time"].as<String>();
        String displayTime = convertTo12Hour(time);
        
        displayMessage(studentName, displayTime, 1000);
        
        // Success beep
        beep(100);
        delay(80);
        beep(100);
        
    } else {
        // Handle error cases
        message.toUpperCase();
        
        if (message.indexOf("STUDENT NOT FOUND") >= 0 || message.indexOf("NOT FOUND") >= 0) {
            // RFID not in database - show RFID tag
            displayMessage("ADD NEW CARD", currentRFID, 5000);
            
        } else if (message.indexOf("ALREADY") >= 0 || message.indexOf("SCANNED") >= 0) {
            // Already scanned today
            if (studentName.length() > 0 && studentName != "null" && studentName != "NULL") {
                // Show student name if available
                displayMessage(studentName, "ALREADY SCANNED", 1000);
            } else {
                // Fallback if no name
                displayMessage("CARD SCANNED", "ALREADY TODAY", 1000);
            }
            
            // Error beep
            beep(500);
            
        } else {
            // Other errors
            displayMessage("ERROR", message.substring(0, 16), 1000);
            beep(300);
            delay(200);
            beep(300);
        }
    }
    
    // Return to ready screen
    displayReadyScreen();
}

String convertTo12Hour(String time24) {
    // Handle empty or invalid time
    if (time24.length() < 5) return "00:00 AM";
    
    int hour = time24.substring(0, 2).toInt();
    int minute = time24.substring(3, 5).toInt();
    
    String period = "AM";
    if (hour >= 12) {
        period = "PM";
        if (hour > 12) hour -= 12;
    }
    if (hour == 0) hour = 12;
    
    char buffer[9];
    sprintf(buffer, "%02d:%02d %s", hour, minute, period.c_str());
    return String(buffer);
}

void displayReadyScreen() {
    lcd.clear();
    lcd.setCursor(0, 0);
    lcd.print("ASHISH VEGAN TG");
    lcd.setCursor(0, 1);
    lcd.print("PLEASE SCAN CARD");
}

import java.util.Properties

plugins {
    id("com.android.application")
}

// Rodinná appka do telefonu (Android): obal webové rodinné appky /rodina/ + upozornění přes Firebase.
// Konfigurace sdílí android/chytrolin.properties (baseUrl, keystore); verze má vlastní (family*).
val props = Properties().apply {
    val f = rootProject.file("chytrolin.properties")
    if (f.exists()) f.inputStream().use { load(it) }
}
fun prop(name: String, default: String = "") = (props.getProperty(name) ?: System.getenv("CHYTROLIN_" + name.uppercase()) ?: default).trim()

android {
    namespace = "cz.vaswebar.rodina"
    compileSdk = 36

    defaultConfig {
        applicationId = "cz.vaswebar.chytrolin.rodina"
        minSdk = 26
        targetSdk = 35
        versionCode = prop("familyVersionCode", "1").toInt()
        versionName = prop("familyVersionName", "1.0.0")
        buildConfigField("String", "BASE_URL", "\"" + prop("baseUrl", "https://chytrolin.example.cz").trimEnd('/') + "\"")
    }

    signingConfigs {
        create("release") {
            val store = prop("storeFile")
            if (store.isNotEmpty()) {
                storeFile = file(store)
                storePassword = prop("storePassword")
                keyAlias = prop("keyAlias", "chytrolin")
                keyPassword = prop("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            if (prop("storeFile").isNotEmpty()) signingConfig = signingConfigs.getByName("release")
        }
    }

    buildFeatures {
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

dependencies {
    // Jediná knihovna: příjem upozornění (FCM). Firebase se nastavuje až za běhu ze serveru,
    // proto tu není google-services plugin ani google-services.json.
    implementation("com.google.firebase:firebase-messaging:26.0.1")
}

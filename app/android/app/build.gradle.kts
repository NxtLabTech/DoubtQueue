import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

val releaseKeyPropertiesFile = rootProject.file("key.properties")
val releaseKeyProperties = Properties()
if (releaseKeyPropertiesFile.exists()) {
    releaseKeyPropertiesFile.inputStream().use { input ->
        releaseKeyProperties.load(input)
    }
}

android {
    namespace = "com.nxtlabtech.doubtqueue"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        applicationId = "com.nxtlabtech.doubtqueue"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (releaseKeyPropertiesFile.exists()) {
            create("release") {
                val requiredProperties = listOf(
                    "storeFile",
                    "storePassword",
                    "keyAlias",
                    "keyPassword",
                )
                val missingProperties = requiredProperties.filter {
                    releaseKeyProperties.getProperty(it).isNullOrBlank()
                }
                require(missingProperties.isEmpty()) {
                    "Missing ${missingProperties.joinToString()} in app/android/key.properties"
                }

                keyAlias = requireNotNull(releaseKeyProperties.getProperty("keyAlias"))
                keyPassword = requireNotNull(releaseKeyProperties.getProperty("keyPassword"))
                storePassword = requireNotNull(releaseKeyProperties.getProperty("storePassword"))
                storeFile = rootProject.file(
                    requireNotNull(releaseKeyProperties.getProperty("storeFile")),
                )
                require(storeFile?.isFile == true) {
                    "The keystore specified in app/android/key.properties does not exist"
                }
            }
        }
    }

    buildTypes {
        release {
            signingConfig = if (releaseKeyPropertiesFile.exists()) {
                signingConfigs.getByName("release")
            } else {
                null
            }
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

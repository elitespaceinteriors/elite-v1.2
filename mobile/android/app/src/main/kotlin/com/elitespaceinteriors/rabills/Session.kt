package com.elitespaceinteriors.rabills

import android.content.Context
import android.net.Uri
import android.os.Build
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import java.security.KeyStore
import java.security.MessageDigest
import java.security.SecureRandom
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec
import androidx.core.content.edit
import androidx.core.net.toUri

/** The signed-in account. The access token is encrypted with a key that never leaves the phone's Android Keystore. */
class Session(context: Context) {
    private val prefs = context.getSharedPreferences("session", Context.MODE_PRIVATE)
    @Volatile private var cached: String? = null

    val accountId: Long get() = prefs.getLong("account", 0)
    val name: String get() = prefs.getString("name", "").orEmpty()
    val mayCreate: Boolean get() = prefs.getBoolean("create", false)
    val signedIn: Boolean get() = token() != null && accountId != 0L

    fun token(): String? = cached ?: prefs.getString("token", null)?.let { runCatching { decrypt(it) }.getOrNull() }?.also { cached = it }

    fun saveToken(token: String) { cached = token; prefs.edit { putString("token", encrypt(token)) } }
    fun saveAccount(me: Me) = prefs.edit { putLong("account", me.id); putString("name", me.name); putBoolean("create", me.can.create) }

    /** The account number stays, so its unsent entries can be counted and sent after signing in again. */
    fun clear() { cached = null; prefs.edit { remove("token") } }

    // --- website sign-in (PKCE): the verifier stays here, so a stolen code is useless on another phone or app.

    fun startSignIn(): Uri {
        val verifier = random(); val state = random()
        prefs.edit { putString("verifier", verifier); putString("state", state) }
        val challenge = encode(MessageDigest.getInstance("SHA-256").digest(verifier.toByteArray()))
        return "${BuildConfig.SERVER_URL}/mobile/connect".toUri().buildUpon().appendQueryParameter("challenge", challenge)
            .appendQueryParameter("state", state).appendQueryParameter("device", "${Build.MANUFACTURER} ${Build.MODEL}".take(80)).build()
    }

    /** @return the code and verifier when the reply belongs to the sign-in started on this phone */
    fun finishSignIn(reply: Uri): Pair<String, String>? {
        val state = prefs.getString("state", null); val verifier = prefs.getString("verifier", null); val code = reply.getQueryParameter("code")
        if (state == null || verifier == null || code == null || reply.getQueryParameter("state") != state) return null
        prefs.edit { remove("state"); remove("verifier") }
        return code to verifier
    }

    private fun random() = encode(ByteArray(48).also { SecureRandom().nextBytes(it) })
    private fun encode(bytes: ByteArray) = Base64.encodeToString(bytes, Base64.URL_SAFE or Base64.NO_WRAP or Base64.NO_PADDING)

    private fun key(): SecretKey {
        val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (store.getKey("session", null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").apply {
            init(KeyGenParameterSpec.Builder("session", KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).setKeySize(256).build())
        }.generateKey()
    }

    private fun encrypt(value: String): String {
        val cipher = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.ENCRYPT_MODE, key()) }
        return encode(cipher.iv + cipher.doFinal(value.toByteArray()))
    }

    private fun decrypt(value: String): String {
        val bytes = Base64.decode(value, Base64.URL_SAFE)
        val cipher = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, bytes, 0, 12)) }
        return String(cipher.doFinal(bytes, 12, bytes.size - 12))
    }
}

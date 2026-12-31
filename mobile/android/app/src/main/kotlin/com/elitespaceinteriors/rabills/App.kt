package com.elitespaceinteriors.rabills

import android.app.Application
import android.content.Context
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import kotlinx.coroutines.flow.MutableStateFlow
import java.io.File
import java.util.concurrent.TimeUnit

class App : Application() {
    val session by lazy { Session(this) }
    val database by lazy { Database(this) { session.accountId } }
    val api by lazy { Api(BuildConfig.SERVER_URL) { session.token() } }
    val sync by lazy { Sync(database, api) }
    val signedIn by lazy { MutableStateFlow(session.signedIn) }

    suspend fun finishSignIn(code: String, verifier: String) {
        session.saveToken(api.exchange(code, verifier))
        try {
            session.saveAccount(api.me())
        } catch (e: Exception) {
            session.clear()
            throw e
        }
        signedIn.value = true
        sendInBackground()
    }

    /** The server ended the session. Unsent entries stay on the phone for this account. */
    fun sessionEnded() { session.clear(); signedIn.value = false }

    suspend fun signOut() {
        try { api.signOut() } catch (e: Offline) { } catch (e: SignedOut) { } catch (e: Refused) { }
        sessionEnded()
        database.forgetBills()
        File(cacheDir, "bills").deleteRecursively()
    }

    /** Sends waiting measurements as soon as there is a connection, even if the app has been closed. */
    fun sendInBackground() {
        WorkManager.getInstance(this).enqueueUniqueWork("send", ExistingWorkPolicy.APPEND_OR_REPLACE, OneTimeWorkRequestBuilder<SendWorker>()
            .setConstraints(Constraints(requiredNetworkType = NetworkType.CONNECTED)).setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 15, TimeUnit.SECONDS).build())
    }
}

class SendWorker(context: Context, parameters: WorkerParameters) : CoroutineWorker(context, parameters) {
    override suspend fun doWork(): Result {
        val app = applicationContext as App
        if (!app.session.signedIn) return Result.success()
        return try {
            app.sync.send()
            Result.success()
        } catch (e: SignedOut) {
            app.sessionEnded()
            Result.success()
        } catch (e: Offline) {
            Result.retry()
        }
    }
}

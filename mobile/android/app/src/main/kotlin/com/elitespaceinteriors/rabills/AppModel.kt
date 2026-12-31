package com.elitespaceinteriors.rabills

import android.app.Application
import android.net.Uri
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch
import kotlinx.serialization.builtins.ListSerializer
import java.io.File
import java.util.UUID

/** State shared by the screens. */
class AppModel(application: Application) : AndroidViewModel(application) {
    val app = application as App
    val signedIn = app.signedIn
    val changes = app.database.version

    var message by mutableStateOf<String?>(null)
    var signingIn by mutableStateOf(false); private set

    // Bills list
    var bills by mutableStateOf(cachedBills()); private set
    var billsNext by mutableStateOf<Int?>(null); private set
    var billsLoading by mutableStateOf(false); private set
    var billsOffline by mutableStateOf(false); private set
    private var billsJob: Job? = null

    // Purchase orders to bill
    var orders by mutableStateOf<List<PurchaseOrder>>(emptyList()); private set
    var ordersNext by mutableStateOf<Int?>(null); private set
    var ordersLoading by mutableStateOf(false); private set
    var ordersProblem by mutableStateOf<String?>(null); private set
    private var ordersJob: Job? = null

    private fun cachedBills(): List<BillRow> = app.database.saved("bills")
        ?.let { runCatching { json.decodeFromString(ListSerializer(BillRow.serializer()), it) }.getOrNull() }.orEmpty()

    fun bill(id: Long): Bill? = app.database.bill(id)
    fun pending(billId: Long? = null) = app.database.pending(billId)

    fun finishSignIn(reply: Uri) {
        val (code, verifier) = app.session.finishSignIn(reply) ?: run { message = "That sign-in did not start on this phone. Please try again."; return }
        signingIn = true
        attempt(done = { signingIn = false }) { app.finishSignIn(code, verifier); loadBills("") }
    }

    fun signOut() = attempt { app.signOut(); bills = emptyList(); orders = emptyList() }

    fun loadBills(search: String, more: Boolean = false) {
        if (more && billsLoading) return
        billsJob?.cancel()
        billsLoading = true
        billsJob = attempt(offline = { billsOffline = true }, done = { billsLoading = false }) {
            val page = app.api.bills(search, if (more) billsNext ?: return@attempt else 1)
            bills = if (more) (bills + page.data).distinctBy { it.id } else page.data
            billsNext = page.nextPage
            billsOffline = false
            if (search.isBlank() && !more) app.database.save("bills", json.encodeToString(ListSerializer(BillRow.serializer()), page.data))
        }
    }

    fun loadOrders(search: String, more: Boolean = false) {
        if (more && ordersLoading) return
        ordersJob?.cancel()
        ordersLoading = true
        ordersProblem = null
        ordersJob = attempt(offline = { ordersProblem = "Drafting a bill needs a connection." }, done = { ordersLoading = false }) {
            val page = app.api.purchaseOrders(search, if (more) ordersNext ?: return@attempt else 1)
            orders = if (more) (orders + page.data).distinctBy { it.id } else page.data
            ordersNext = page.nextPage
        }
    }

    fun refreshBill(id: Long, done: () -> Unit = {}) = attempt(offline = { if (bill(id) == null) message = "Connect once to open this bill." }, done = done) {
        app.sync.send()
        app.database.saveBill(app.api.bill(id))
    }

    /** [token] is created once per confirmation, so tapping again after a lost reply opens the same draft. */
    fun draft(order: PurchaseOrder, token: String, done: () -> Unit, open: (Long) -> Unit) = attempt(done = done) {
        val bill = app.api.draft(order.id, token)
        app.database.saveBill(bill)
        open(bill.id)
        loadBills("")
    }

    fun saveLine(billId: Long, itemId: Long, line: Line) { app.sync.save(billId, itemId, line.cleaned()); send() }
    fun deleteLine(billId: Long, itemId: Long, line: Line) { app.sync.delete(billId, itemId, line); send() }
    fun undoDelete(billId: Long, itemId: Long, line: Line) { app.sync.undoDelete(billId, itemId, line, UUID.randomUUID().toString()); send() }
    fun keepMine(change: Pending) { app.sync.keepMine(change); send() }
    fun keepTheirs(change: Pending) { app.sync.keepTheirs(change); refreshBill(change.billId) }
    fun retry(change: Pending) { app.sync.retry(change); send() }

    /** Try now; if there is no connection, Android sends as soon as one returns. */
    fun send() = attempt(offline = { app.sendInBackground() }) { if (pending().isNotEmpty()) app.sync.send() }

    fun submit(bill: Bill, remark: String, done: (Boolean) -> Unit) {
        var submitted = false
        attempt(done = { done(submitted) }) {
            app.sync.send()
            if (pending(bill.id).isNotEmpty()) { message = "Some measurements have not been accepted yet. Check them first."; return@attempt }
            app.database.saveBill(app.api.submit(bill, remark))
            submitted = true
            message = "RA${bill.sequence} submitted."
            loadBills("")
        }
    }

    suspend fun sheet(billId: Long, name: String) = app.api.sheet(billId, name)

    fun download(bill: Bill, format: String, done: () -> Unit, ready: (File) -> Unit) = attempt(done = done) {
        val folder = File(app.cacheDir, "bills").apply { mkdirs() }
        val name = "${bill.poNumber}-RA${bill.sequence}".replace(Regex("[^A-Za-z0-9]+"), "-").trim('-')
        val file = File(folder, "$name.$format")
        app.api.download(bill.id, format, file)
        ready(file)
    }

    private fun attempt(offline: ((Offline) -> Unit)? = null, done: () -> Unit = {}, action: suspend () -> Unit): Job = viewModelScope.launch {
        try {
            action()
        } catch (e: CancellationException) {
            throw e
        } catch (e: Offline) {
            if (offline != null) offline(e) else message = "No connection. Try again when you are online."
        } catch (e: SignedOut) {
            if (signedIn.value) message = "Your sign-in has ended. Sign in again; unsent entries are still on this phone."
            app.sessionEnded()
        } catch (e: Refused) {
            message = e.message
        } catch (e: Exception) {
            message = "Something went wrong. Please try again."
            android.util.Log.e("RaBills", "Unexpected failure", e)
        } finally {
            // A cancelled search leaves the loading state to the search that replaced it.
            if (coroutineContext[Job]?.isCancelled != true) done()
        }
    }
}

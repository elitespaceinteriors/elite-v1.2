package com.elitespaceinteriors.rabills.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import com.elitespaceinteriors.rabills.*
import kotlinx.coroutines.delay
import java.util.UUID

/** Searches shortly after typing stops, and loads the next page near the end of the list. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable private fun SearchList(title: String, hint: String, loading: Boolean, next: Int?, count: Int, load: (String, Boolean) -> Unit, content: androidx.compose.foundation.lazy.LazyListScope.(String) -> Unit) {
    var search by rememberSaveable { mutableStateOf("") }
    val list = rememberLazyListState()
    LaunchedEffect(search) { if (search.isNotEmpty()) delay(350); load(search.trim(), false) }
    val nearEnd by remember { derivedStateOf { (list.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0) >= list.layoutInfo.totalItemsCount - 4 } }
    LaunchedEffect(nearEnd, next, count) { if (nearEnd && next != null) load(search.trim(), true) }
    PullToRefreshBox(loading, { load(search.trim(), false) }, Modifier.fillMaxSize().statusBarsPadding()) {
        LazyColumn(Modifier.fillMaxSize(), list, contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item {
                Text(title, Modifier.semantics { heading() }, style = MaterialTheme.typography.headlineSmall)
                OutlinedTextField(search, { search = it }, Modifier.fillMaxWidth().padding(top = 12.dp), label = { Text(hint) }, singleLine = true,
                    keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                    trailingIcon = if (search.isEmpty()) null else { { IconButton({ search = "" }) { Icon(Icons.Close, "Clear search") } } })
            }
            content(search.trim())
        }
    }
}

@Composable fun BillsScreen(model: AppModel, open: (Long) -> Unit) {
    val version by model.changes.collectAsState()
    val waiting = remember(version) { model.pending().groupBy { it.billId } }
    SearchList("RA bills", "Search RA number or client", model.billsLoading, model.billsNext, model.bills.size, model::loadBills) { search ->
        if (model.billsOffline) item { Notice("No connection. Showing the bills last loaded on this phone.", action = "Retry") { model.loadBills(search) } }
        items(model.bills, { it.id }) { bill ->
            Panel(Modifier.clip(MaterialTheme.shapes.large).clickable { open(bill.id) }) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(bill.raNumber, Modifier.weight(1f), style = MaterialTheme.typography.titleMedium, color = Burgundy)
                    StatusBadge(bill.status)
                }
                Text(bill.client, Modifier.padding(top = 6.dp))
                Text(listOf("RA${bill.sequence}" + if (bill.isFinal) " (final)" else "", bill.project, bill.poNumber).filter { it.isNotBlank() }.joinToString(" · "), color = Muted, style = MaterialTheme.typography.bodySmall)
                Row(Modifier.padding(top = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                    Text("Total including GST", Modifier.weight(1f), color = Muted, style = MaterialTheme.typography.bodySmall)
                    Text(bill.total, style = MaterialTheme.typography.titleMedium.merge(Figures))
                }
                waiting[bill.id]?.let { Badge(if (it.any { p -> p.problem != null }) "Needs attention" else "${it.size} waiting to send", Warning, WarningTint) }
            }
        }
        if (model.bills.isEmpty() && !model.billsLoading) item {
            if (search.isEmpty()) Empty(Icons.Bill, "No RA bills yet", "Bills drafted from an approved purchase order appear here.")
            else Empty(Icons.Bill, "No matching bills", "Try another RA number or client name.")
        }
    }
}

@Composable fun NewBillScreen(model: AppModel, open: (Long) -> Unit) {
    var chosen by remember { mutableStateOf<PurchaseOrder?>(null) }
    SearchList("New RA bill", "Search approved PO or client", model.ordersLoading, model.ordersNext, model.orders.size, model::loadOrders) { search ->
        model.ordersProblem?.let { problem -> item { Notice(problem, action = "Retry") { model.loadOrders(search) } } }
        items(model.orders, { it.id }) { order ->
            Panel(Modifier.clip(MaterialTheme.shapes.large).clickable { chosen = order }) {
                Text(order.poNumber, style = MaterialTheme.typography.titleMedium, color = Burgundy)
                Text(order.client, Modifier.padding(top = 4.dp))
                Text(listOf(order.project, order.location, "${order.itemCount} items").filter { it.isNotBlank() }.joinToString(" · "), color = Muted, style = MaterialTheme.typography.bodySmall)
            }
        }
        if (model.orders.isEmpty() && !model.ordersLoading && model.ordersProblem == null) item {
            Empty(Icons.Bill, if (search.isEmpty()) "No approved purchase orders" else "No matching purchase orders", "Only approved purchase orders can be billed.")
        }
    }
    chosen?.let { order ->
        var busy by remember { mutableStateOf(false) }
        val token = rememberSaveable(order.id) { UUID.randomUUID().toString() }
        AlertDialog({ if (!busy) chosen = null }, title = { Text("Draft an RA bill?") },
            text = { Text("A new draft will be created for ${order.poNumber}, ${order.client}.") },
            confirmButton = { TextButton({ busy = true; model.draft(order, token, { busy = false }) { chosen = null; open(it) } }, enabled = !busy) { Text(if (busy) "Drafting…" else "Draft RA bill") } },
            dismissButton = { TextButton({ chosen = null }, enabled = !busy) { Text("Cancel") } })
    }
}

@Composable fun AccountScreen(model: AppModel, open: (Long) -> Unit) {
    val version by model.changes.collectAsState()
    val waiting = remember(version) { model.pending() }
    var confirm by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxSize().statusBarsPadding().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
        Text("Account", Modifier.semantics { heading() }, style = MaterialTheme.typography.headlineSmall)
        Panel {
            Text(model.app.session.name, style = MaterialTheme.typography.titleMedium)
            Text("Signed in on this phone", color = Muted)
        }
        Panel {
            Text("Unsent measurements", style = MaterialTheme.typography.titleMedium)
            Text(if (waiting.isEmpty()) "Everything on this phone has been sent." else "They are sent automatically when there is a connection.", color = Muted)
            waiting.groupBy { it.billId }.forEach { (id, changes) ->
                TextButton({ open(id) }, Modifier.heightIn(min = 48.dp)) { Text("${model.bill(id)?.raNumber ?: "Bill"}: ${changes.size} " + if (changes.any { it.problem != null }) "to check" else "waiting") }
            }
            if (waiting.isNotEmpty()) QuietButton("Send now", Modifier.fillMaxWidth()) { model.send() }
        }
        QuietButton("Sign out", Modifier.fillMaxWidth()) { confirm = true }
        Text("Version ${BuildConfig.VERSION_NAME}", color = Muted, style = MaterialTheme.typography.bodySmall)
    }
    if (confirm) AlertDialog({ confirm = false }, title = { Text("Sign out?") },
        text = { Text(if (waiting.isEmpty()) "Saved bills will be removed from this phone." else "${waiting.size} measurements have not been sent. They stay on this phone and are sent after you sign in again with this account.") },
        confirmButton = { TextButton({ confirm = false; model.signOut() }) { Text("Sign out") } }, dismissButton = { TextButton({ confirm = false }) { Text("Cancel") } })
}

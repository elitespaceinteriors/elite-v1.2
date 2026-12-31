package com.elitespaceinteriors.rabills

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.KSerializer
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.put
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File
import java.io.IOException
import java.util.concurrent.TimeUnit

/** No connection, a timeout, or a busy server: try again later. */
class Offline(cause: Throwable? = null) : IOException("No connection. Your entries are safe on this phone.", cause)

/** The server answered no. [current] is its copy of the line when someone else changed it. */
class Refused(val status: Int, message: String, val current: Line? = null) : Exception(message)

class SignedOut : Exception("Sign in again to continue.")

/** What sending measurements needs, so it can be tested without a server. */
interface Remote {
    suspend fun bill(id: Long): Bill
    suspend fun save(change: Pending): Bill
    suspend fun delete(change: Pending, revision: Int): Bill
}

class Api(server: String, private val token: () -> String?) : Remote {
    private val base: HttpUrl = "$server/api/mobile/v1/".toHttpUrl()
    private val client = OkHttpClient.Builder().connectTimeout(10, TimeUnit.SECONDS).readTimeout(45, TimeUnit.SECONDS)
        .followRedirects(false).build()

    suspend fun exchange(code: String, verifier: String): String = send("POST", listOf("token"), body = buildJsonObject { put("code", code); put("verifier", verifier) })
        .jsonObject.getValue("token").jsonPrimitive.content

    suspend fun signOut() { send("DELETE", listOf("token")) }
    suspend fun me(): Me = get(Me.serializer(), listOf("me"))
    suspend fun bills(search: String, page: Int): Page<BillRow> = get(Page.serializer(BillRow.serializer()), listOf("bills"), "q" to search, "page" to "$page")
    suspend fun purchaseOrders(search: String, page: Int): Page<PurchaseOrder> =
        get(Page.serializer(PurchaseOrder.serializer()), listOf("purchase-orders"), "q" to search, "page" to "$page")

    suspend fun draft(purchaseOrder: Long, creationToken: String): Bill = bill(send("POST", listOf("bills"),
        body = buildJsonObject { put("purchase_order_id", purchaseOrder); put("creation_token", creationToken) }))

    override suspend fun bill(id: Long): Bill = get(Bill.serializer(), listOf("bills", "$id"))

    override suspend fun save(change: Pending): Bill = bill(send("PUT", path(change), body = buildJsonObject {
        put("item_id", change.itemId)
        put("base_revision", change.baseRevision?.let { JsonPrimitive(it) } ?: JsonNull)
        change.line.let { put("location", it.location); put("count", it.count); put("length", it.length); put("width", it.width); put("height", it.height); put("basis", it.basis) }
    }))

    override suspend fun delete(change: Pending, revision: Int): Bill = bill(send("DELETE", path(change), body = buildJsonObject { put("base_revision", revision) }))

    suspend fun sheet(bill: Long, name: String): Sheet = get(Sheet.serializer(), listOf("bills", "$bill", "sheets", name))

    suspend fun submit(bill: Bill, remark: String): Bill = bill(send("POST", listOf("bills", "${bill.id}", "submit"),
        body = buildJsonObject { put("lock_version", bill.lockVersion); put("remark", remark) }))

    suspend fun download(bill: Long, format: String, target: File) = withContext(Dispatchers.IO) {
        call("GET", listOf("bills", "$bill", "download", format)) { response ->
            val partial = File(target.path + ".part")
            partial.outputStream().use { response.body.byteStream().copyTo(it) }
            if (!partial.renameTo(target)) throw IOException("The file could not be saved.")
        }
    }

    private fun path(change: Pending) = listOf("bills", "${change.billId}", "measurements", change.line.uuid)
    private fun bill(element: JsonElement) = json.decodeFromJsonElement(Bill.serializer(), element)
    private suspend fun <T> get(type: KSerializer<T>, path: List<String>, vararg query: Pair<String, String>): T =
        json.decodeFromJsonElement(type, send("GET", path, query.toList()))

    private suspend fun send(method: String, path: List<String>, query: List<Pair<String, String>> = emptyList(), body: JsonObject? = null): JsonElement =
        withContext(Dispatchers.IO) { call(method, path, query, body) { json.parseToJsonElement(it.body.string()) } }

    private fun <T> call(method: String, path: List<String>, query: List<Pair<String, String>> = emptyList(), body: JsonObject? = null, read: (okhttp3.Response) -> T): T {
        val url = base.newBuilder().apply { path.forEach { addPathSegment(it) }; query.forEach { (k, v) -> if (v.isNotBlank()) addQueryParameter(k, v) } }.build()
        val request = Request.Builder().url(url).header("Accept", "application/json").apply { token()?.let { header("Authorization", "Bearer $it") } }
            .method(method, body?.toString()?.toRequestBody("application/json".toMediaType()) ?: if (method == "POST" || method == "PUT") ByteArray(0).toRequestBody() else null).build()
        try {
            client.newCall(request).execute().use { response ->
                if (response.isSuccessful) return read(response)
                if (response.code == 401) throw SignedOut()
                if (response.code >= 500 || response.code == 429 || response.code == 408) throw Offline()
                val error = runCatching { json.parseToJsonElement(response.body.string()).jsonObject }.getOrNull()
                val current = error?.get("current")?.takeIf { it is JsonObject }?.let { json.decodeFromJsonElement(Line.serializer(), it) }
                val message = error?.get("message")?.jsonPrimitive?.contentOrNull
                throw Refused(response.code, when {
                    response.code == 403 -> "Your account does not have permission for this."
                    message.isNullOrBlank() -> "The server could not accept this."
                    else -> message
                }, current)
            }
        } catch (e: Offline) {
            throw e
        } catch (e: IOException) {
            throw Offline(e)
        }
    }
}

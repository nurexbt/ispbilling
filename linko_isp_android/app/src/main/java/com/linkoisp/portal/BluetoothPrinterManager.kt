package com.linkoisp.portal

import android.Manifest
import android.annotation.SuppressLint
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothManager
import android.bluetooth.BluetoothSocket
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.os.Handler
import android.os.Looper
import androidx.core.content.ContextCompat
import java.io.OutputStream
import java.util.UUID
import java.util.concurrent.Executors

data class BtPrinterItem(
    val name: String,
    val mac: String,
    val isPaired: Boolean
)

class BluetoothPrinterManager(private val context: Context) {

    companion object {
        private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")

        fun requiredPermissions(): Array<String> {
            return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                arrayOf(
                    Manifest.permission.BLUETOOTH_CONNECT,
                    Manifest.permission.BLUETOOTH_SCAN
                )
            } else {
                arrayOf(
                    Manifest.permission.ACCESS_FINE_LOCATION
                )
            }
        }

        fun hasPermissions(ctx: Context): Boolean {
            return requiredPermissions().all { perm ->
                ContextCompat.checkSelfPermission(ctx, perm) == PackageManager.PERMISSION_GRANTED
            }
        }
    }

    private val mainHandler = Handler(Looper.getMainLooper())
    private val ioExecutor = Executors.newSingleThreadExecutor()

    private val btAdapter: BluetoothAdapter?
        get() {
            val mgr = context.getSystemService(Context.BLUETOOTH_SERVICE) as? BluetoothManager
            return mgr?.adapter ?: @Suppress("DEPRECATION") BluetoothAdapter.getDefaultAdapter()
        }

    @Volatile
    private var socket: BluetoothSocket? = null
    @Volatile
    private var outputStream: OutputStream? = null
    @Volatile
    private var connectedMac: String? = null
    @Volatile
    private var connectedName: String? = null

    fun isBluetoothSupported(): Boolean = btAdapter != null

    fun isBluetoothEnabled(): Boolean = btAdapter?.isEnabled == true

    fun isConnected(): Boolean = socket?.isConnected == true && outputStream != null

    fun getConnectedName(): String? = if (isConnected()) connectedName else null

    fun getConnectedMac(): String? = if (isConnected()) connectedMac else null

    @SuppressLint("MissingPermission")
    fun getPairedPrinters(): List<BtPrinterItem> {
        if (!hasPermissions(context)) return emptyList()
        val adapter = btAdapter ?: return emptyList()
        return try {
            adapter.bondedDevices
                ?.map { dev ->
                    BtPrinterItem(
                        name = dev.name?.ifBlank { "Bluetooth Device" } ?: "Bluetooth Device",
                        mac = dev.address,
                        isPaired = true
                    )
                }
                ?.sortedBy { it.name.lowercase() }
                ?: emptyList()
        } catch (_: Throwable) {
            emptyList()
        }
    }

    @SuppressLint("MissingPermission")
    fun startDiscovery(): Boolean {
        if (!hasPermissions(context)) return false
        val adapter = btAdapter ?: return false
        return try {
            if (adapter.isDiscovering) adapter.cancelDiscovery()
            adapter.startDiscovery()
        } catch (_: Throwable) {
            false
        }
    }

    @SuppressLint("MissingPermission")
    fun stopDiscovery() {
        if (!hasPermissions(context)) return
        try {
            if (btAdapter?.isDiscovering == true) btAdapter?.cancelDiscovery()
        } catch (_: Throwable) {
        }
    }

    fun connect(mac: String, name: String, callback: (Boolean, String) -> Unit) {
        if (!hasPermissions(context)) {
            postCallback(callback, false, "Bluetooth permission is required.")
            return
        }
        val adapter = btAdapter
        if (adapter == null || !adapter.isEnabled) {
            postCallback(callback, false, "Please enable Bluetooth first.")
            return
        }

        ioExecutor.execute {
            try {
                closeSocketQuietly()
                val sock = openRfcommSocket(adapter, mac)
                socket = sock
                outputStream = sock.outputStream
                connectedMac = mac
                connectedName = name
                AppPrefs.savePrinter(context, mac, name)
                postCallback(callback, true, "Connected to $name")
            } catch (e: Throwable) {
                closeSocketQuietly()
                postCallback(callback, false, "Failed to connect: ${e.message ?: "Check printer power/range"}")
            }
        }
    }

    fun disconnect(clearSaved: Boolean = false) {
        ioExecutor.execute {
            closeSocketQuietly()
            connectedMac = null
            connectedName = null
            if (clearSaved) AppPrefs.clearPrinter(context)
        }
    }

    fun printBytes(bytes: ByteArray, callback: (Boolean, String) -> Unit) {
        if (!hasPermissions(context)) {
            postCallback(callback, false, "Bluetooth permission is required.")
            return
        }
        val targetMac = connectedMac ?: AppPrefs.getPrinterMac(context)
        val targetName = connectedName ?: AppPrefs.getPrinterName(context) ?: "POS Printer"
        if (targetMac.isNullOrBlank()) {
            postCallback(callback, false, "No Bluetooth printer selected.")
            return
        }

        ioExecutor.execute {
            try {
                writeWithAutoReconnect(targetMac, targetName, bytes)
                postCallback(callback, true, "Printed to $targetName")
            } catch (e: Throwable) {
                closeSocketQuietly()
                postCallback(callback, false, "Print failed: ${e.message ?: "Printer disconnected"}")
            }
        }
    }

    @SuppressLint("MissingPermission")
    private fun writeWithAutoReconnect(targetMac: String, targetName: String, bytes: ByteArray) {
        val adapter = btAdapter
        if (adapter == null || !adapter.isEnabled) {
            throw IllegalStateException("Bluetooth is off. Turn on Bluetooth to print.")
        }

        if (isConnected()) {
            try {
                val out = outputStream ?: throw IllegalStateException("Printer stream closed")
                out.write(bytes)
                out.flush()
                return
            } catch (_: Throwable) {
                // Existing socket went stale (printer slept/disconnected); close and reconnect once
                closeSocketQuietly()
            }
        }

        val sock = openRfcommSocket(adapter, targetMac)
        socket = sock
        outputStream = sock.outputStream
        connectedMac = targetMac
        connectedName = targetName
        val out = outputStream ?: throw IllegalStateException("Printer stream closed")
        out.write(bytes)
        out.flush()
    }

    @SuppressLint("MissingPermission")
    private fun openRfcommSocket(adapter: BluetoothAdapter, mac: String): BluetoothSocket {
        if (adapter.isDiscovering) adapter.cancelDiscovery()
        val device: BluetoothDevice = adapter.getRemoteDevice(mac)
        return try {
            val primary = device.createRfcommSocketToServiceRecord(SPP_UUID)
            primary.connect()
            primary
        } catch (_: Throwable) {
            // Fallback reflection channel 1 used by portable ESC/POS thermal printers
            val method = device.javaClass.getMethod("createRfcommSocket", Int::class.javaPrimitiveType)
            val fallback = method.invoke(device, 1) as BluetoothSocket
            fallback.connect()
            fallback
        }
    }

    private fun closeSocketQuietly() {
        try { outputStream?.close() } catch (_: Throwable) {}
        try { socket?.close() } catch (_: Throwable) {}
        outputStream = null
        socket = null
    }

    private fun postCallback(callback: (Boolean, String) -> Unit, ok: Boolean, msg: String) {
        mainHandler.post { callback(ok, msg) }
    }
}

import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:aldiaproyect_mobile/models/order_model.dart';
import 'package:aldiaproyect_mobile/services/realtime_service.dart';
import 'package:aldiaproyect_mobile/services/api_service.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  runApp(const RedClienteApp());
}

class RedClienteApp extends StatelessWidget {
  const RedClienteApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'RedCliente - Repartidor',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF059669)),
        useMaterial3: true,
      ),
      home: const RepartidorHomePage(),
    );
  }
}

class RepartidorHomePage extends StatefulWidget {
  const RepartidorHomePage({super.key});

  @override
  State<RepartidorHomePage> createState() => _RepartidorHomePageState();
}

class _RepartidorHomePageState extends State<RepartidorHomePage> {
  final RealtimeService _realtime = RealtimeService();
  final ApiService _api = ApiService();
  final List<Order> _poolOrders = [];
  final List<Order> _activeOrders = [];
  bool _isLoading = true;
  bool _isConnected = false;

  @override
  void initState() {
    super.initState();
    _init();
  }

  Future<void> _init() async {
    await _realtime.init();
    await _realtime.connect();

    _realtime.statusStream.listen((status) {
      if (!mounted) return;
      setState(() {
        _isConnected = status == RealtimeConnectionStatus.connected ||
            status == RealtimeConnectionStatus.authenticated;
      });
    });

    _realtime.eventStream.listen((event) {
      if (!mounted) return;
      debugPrint('Evento recibido: ${event.event} en ${event.channel}');
    });

    await _cargarOrdenes();

    if (mounted) setState(() => _isLoading = false);
  }

  Future<void> _cargarOrdenes() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('auth_token');

    if (token == null) {
      if (!mounted) return;
      setState(() {
        _poolOrders.addAll([
          Order(
            id: 1,
            numeroPedido: 'PED-001',
            estado: 'preparando',
            dispatchMode: 'internal',
            clienteNombre: 'Juan Pérez',
            clienteTelefono: '+56 9 1234 5678',
            direccionCliente: 'Av. Libertador 1234, Santiago',
            costoEnvio: 2500,
            gananciaEstimada: 500,
            metodoPago: 'tarjeta',
            subtotal: 15000,
            impuesto: 2850,
            total: 17850,
            createdAt: DateTime.now().toIso8601String(),
          ),
          Order(
            id: 2,
            numeroPedido: 'PED-002',
            estado: 'pendiente',
            dispatchMode: 'marketplace',
            clienteNombre: 'María González',
            clienteTelefono: '+56 9 8765 4321',
            direccionCliente: 'Calle Mayor 567, Providencia',
            costoEnvio: 3000,
            gananciaEstimada: 600,
            metodoPago: 'efectivo',
            subtotal: 22000,
            impuesto: 4180,
            total: 26180,
            createdAt: DateTime.now().toIso8601String(),
          ),
        ]);
      });
      return;
    }

    try {
      final result = await _api.fetchOrders(token: token);
      if (!mounted) return;
      setState(() {
        _poolOrders
          ..clear()
          ..addAll(result.pool);
        _activeOrders
          ..clear()
          ..addAll(result.active);
      });
    } catch (e) {
      debugPrint('Error cargando órdenes: $e');
    }
  }

  @override
  void dispose() {
    _realtime.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Repartidor - RedCliente'),
        actions: [
          IconButton(
            icon: Icon(_isConnected ? Icons.wifi : Icons.wifi_off),
            onPressed: _realtime.connect,
            tooltip: _isConnected ? 'Conectado' : 'Desconectado',
          ),
          IconButton(
            icon: const Icon(Icons.refresh),
            onPressed: _cargarOrdenes,
            tooltip: 'Refrescar',
          ),
        ],
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _cargarOrdenes,
              child: ListView.builder(
                padding: const EdgeInsets.all(8),
                itemCount: _poolOrders.length + _activeOrders.length + 2,
                itemBuilder: (context, index) {
                  // Sección: pool de pedidos disponibles
                  if (index == 0) {
                    return _buildSectionHeader('Pedidos disponibles', Icons.inbox);
                  }
                  final poolIndex = index - 1;
                  if (poolIndex < _poolOrders.length) {
                    return OrderCard(
                      order: _poolOrders[poolIndex],
                      onAccepted: () {
                        setState(() {
                          _poolOrders.removeAt(poolIndex);
                        });
                        // Refrescar entregas activas para mostrar el pedido aceptado.
                        _cargarOrdenes();
                      },
                      onRejected: () {
                        setState(() {
                          _poolOrders.removeAt(poolIndex);
                        });
                      },
                      onOrderUpdated: () {
                        setState(() {});
                      },
                    );
                  }
                  // Separador antes de entregas activas
                  final activeHeaderIndex = _poolOrders.length + 1;
                  if (index == activeHeaderIndex) {
                    return _buildSectionHeader(
                      'Mis entregas activas',
                      Icons.local_shipping,
                    );
                  }
                  final activeIndex = index - activeHeaderIndex - 1;
                  if (activeIndex < _activeOrders.length) {
                    return OrderCard(
                      order: _activeOrders[activeIndex],
                      onAccepted: () {},
                      onRejected: () {},
                      onOrderUpdated: () {
                        setState(() {});
                      },
                    );
                  }
                  return const SizedBox.shrink();
                },
              ),
            ),
      floatingActionButton: FloatingActionButton(
        onPressed: _cargarOrdenes,
        child: const Icon(Icons.refresh),
      ),
    );
  }

  Widget _buildSectionHeader(String title, IconData icon) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: Row(
        children: [
          Icon(icon, size: 20, color: Colors.grey[600]),
          const SizedBox(width: 8),
          Text(
            title,
            style: const TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.bold,
              color: Colors.black87,
            ),
          ),
        ],
      ),
    );
  }
}

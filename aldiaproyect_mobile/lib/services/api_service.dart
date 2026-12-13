import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:aldiaproyect_mobile/models/order_model.dart';
import 'package:aldiaproyect_mobile/config/env_config.dart';

class ApiService {
  static final ApiService _instance = ApiService._internal();
  factory ApiService() => _instance;

  ApiService._internal();

  final String baseUrl = EnvConfig.instance.apiBaseUrl;

  /// Resultado combinado de pedidos: pool disponible + entregas activas del repartidor.
  class DeliveryOrdersResult {
    final List<Order> pool;
    final List<Order> active;

    DeliveryOrdersResult({required this.pool, required this.active});
  }

  /// Obtiene pedidos del pool disponibles y las entregas activas del repartidor.
  Future<DeliveryOrdersResult> fetchOrders({String? token}) async {
    final headers = <String, String>{
      'Accept': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    };

    final response = await http.get(
      Uri.parse('$baseUrl/v1/delivery/orders'),
      headers: headers,
    ).timeout(const Duration(seconds: 15));

    if (response.statusCode == 200) {
      final data = jsonDecode(response.body) as Map<String, dynamic>;
      final pool = (data['pool'] as List<dynamic>? ?? [])
          .map((e) => Order.fromJson(e as Map<String, dynamic>))
          .toList();
      final active = (data['pedidos_activos'] as List<dynamic>? ?? [])
          .map((e) => Order.fromJson(e as Map<String, dynamic>))
          .toList();
      return DeliveryOrdersResult(pool: pool, active: active);
    } else if (response.statusCode == 401) {
      throw Exception('No autorizado. Sesión expirada.');
    } else {
      throw Exception('Error al cargar órdenes: ${response.statusCode}');
    }
  }

  /// Acepta un pedido del pool.
  Future<void> acceptOrder({
    required int orderId,
    required String token,
  }) async {
    final response = await http.post(
      Uri.parse('$baseUrl/v1/delivery/orders/$orderId/aceptar'),
      headers: {
        'Accept': 'application/json',
        'Authorization': 'Bearer $token',
        'Content-Type': 'application/json',
      },
    ).timeout(const Duration(seconds: 15));

    if (response.statusCode == 200) {
      return;
    } else if (response.statusCode == 401) {
      throw Exception('No autorizado.');
    } else {
      final data = jsonDecode(response.body) as Map<String, dynamic>;
      throw Exception(data['message'] ?? 'Error al aceptar pedido.');
    }
  }

  /// Rechaza un pedido y lo devuelve al pool.
  Future<void> rejectOrder({
    required int orderId,
    required String token,
    String? motivo,
  }) async {
    final response = await http.post(
      Uri.parse('$baseUrl/v1/delivery/orders/$orderId/rechazar'),
      headers: {
        'Accept': 'application/json',
        'Authorization': 'Bearer $token',
        'Content-Type': 'application/json',
      },
      body: jsonEncode({'motivo': motivo ?? ''}),
    ).timeout(const Duration(seconds: 15));

    if (response.statusCode == 200) {
      return;
    } else if (response.statusCode == 401) {
      throw Exception('No autorizado.');
    } else {
      final data = jsonDecode(response.body) as Map<String, dynamic>;
      throw Exception(data['message'] ?? 'Error al rechazar pedido.');
    }
  }

  /// Modelo para un banco disponible en Chile.
  class Bank {
    final String value;
    final String label;

    Bank({required this.value, required this.label});

    factory Bank.fromJson(Map<String, dynamic> json) {
      return Bank(
        value: json['value'] as String? ?? '',
        label: json['label'] as String? ?? '',
      );
    }
  }

  /// Obtiene la lista de bancos disponibles en Chile para transferencia bancaria.
  Future<List<Bank>> fetchBanks({String? token}) async {
    final headers = <String, String>{
      'Accept': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    };

    final response = await http.get(
      Uri.parse('$baseUrl/v1/driver/banks'),
      headers: headers,
    ).timeout(const Duration(seconds: 15));

    if (response.statusCode == 200) {
      final data = jsonDecode(response.body) as Map<String, dynamic>;
      final banks = (data['banks'] as List<dynamic>? ?? [])
          .map((e) => Bank.fromJson(e as Map<String, dynamic>))
          .toList();
      return banks;
    } else if (response.statusCode == 401) {
      throw Exception('No autorizado. Sesión expirada.');
    } else {
      throw Exception('Error al cargar bancos: ${response.statusCode}');
    }
  }
}

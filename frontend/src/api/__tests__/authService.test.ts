/**
 * Tests for authService
 */

import { describe, it, expect, beforeEach } from 'vitest'
import authService from '../authService'
import { mockUser } from '../../test/mockData'

describe('authService', () => {
  beforeEach(() => {
    // Clear cookies before each test
    document.cookie.split(';').forEach((cookie) => {
      const eqPos = cookie.indexOf('=')
      const name = eqPos > -1 ? cookie.substr(0, eqPos) : cookie
      document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT'
    })
  })

  // People sign in through TYDIR: its entry sends the screens a one-time code.
  describe('enterWithCode', () => {
    it('opens a session with a valid one-time code', async () => {
      await authService.enterWithCode('good-code')

      expect(authService.getToken()).toBe('mock-jwt-token-12345')
    })

    it('refuses a used or expired code and keeps no token', async () => {
      await expect(authService.enterWithCode('used-code')).rejects.toThrow()
      expect(authService.getToken()).toBeNull()
    })
  })

  describe('logout', () => {
    it('should clear token on logout', async () => {
      authService.setToken('test-token')
      expect(authService.getToken()).toBe('test-token')

      await authService.logout()
      expect(authService.getToken()).toBeNull()
    })
  })

  describe('getUser', () => {
    it('should return user data when authenticated', async () => {
      authService.setToken('mock-jwt-token-12345')
      const response = await authService.getUser()

      expect(response?.data).toEqual(mockUser)
    })

    it('should return null when not authenticated', async () => {
      const response = await authService.getUser()
      expect(response).toBeNull()
    })
  })

  describe('token management', () => {
    it('should set and get token correctly', () => {
      authService.setToken('test-token-123')
      expect(authService.getToken()).toBe('test-token-123')
    })

    it('should remove token correctly', () => {
      authService.setToken('test-token-123')
      authService.removeToken()
      expect(authService.getToken()).toBeNull()
    })

    it('should check authentication status', () => {
      expect(authService.isAuthenticated()).toBe(false)
      authService.setToken('test-token')
      expect(authService.isAuthenticated()).toBe(true)
    })

    it('should get auth header correctly', () => {
      authService.setToken('test-token')
      expect(authService.getAuthHeader()).toBe('Bearer test-token')
    })
  })

  describe('getApiBaseUrl', () => {
    it('should return API base URL', () => {
      const url = authService.getApiBaseUrl()
      expect(url).toBe('http://api.test/api/v1')
    })
  })
})

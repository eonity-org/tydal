import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Alert, Box, Button, CircularProgress, Paper, Stack } from '@mui/material'
import authService from '../api/authService'

/**
 * `/enter?code=…`: where TYDAL's /enter sends the browser after checking
 * TYDIR's entry token. The one-time code becomes TYDAL's session, then the
 * person lands in the organization they opened.
 */
function EnterPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const [problem, setProblem] = useState<string | null>(null)

  useEffect(() => {
    const code = params.get('code')
    if (!code) {
      setProblem('This sign-in link is incomplete. Open TYDAL again from your Eonity account.')
      return
    }
    authService.enterWithCode(code)
      .then(() => navigate('/', { replace: true }))
      .catch((e: unknown) => setProblem(e instanceof Error ? e.message : 'This sign-in has expired.'))
  }, [params, navigate])

  return (
    <Box sx={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
      <Paper elevation={0} sx={{ p: 4, maxWidth: 420, width: '100%', border: '1px solid', borderColor: 'divider' }}>
        {problem ? (
          <Stack spacing={2}>
            <Alert severity="warning">{problem}</Alert>
            <Button variant="outlined" onClick={() => navigate('/login')}>Go to sign-in</Button>
          </Stack>
        ) : (
          <Box sx={{ textAlign: 'center' }}><CircularProgress size={28} /></Box>
        )}
      </Paper>
    </Box>
  )
}

export default EnterPage
